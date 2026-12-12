<?php

namespace App\Services;

use App\Mail\StudentEveReminderMail;
use App\Mail\TeacherEveReminderMail;
use App\Models\Club;
use App\Models\ClubClosureDay;
use App\Models\Lesson;
use App\Models\LessonActionLog;
use App\Models\LessonMovementHistory;
use App\Models\PlanningCompactionProposal;
use App\Models\Teacher;
use App\Models\User;
use App\Support\UnionFind;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Proposition de planning (Q593, Q594 du 12/12/2026, validation un par un et impact financier demandés le 12/12).
 *
 * Objectif : réduire ce que le club paie à ses moniteurs pour la journée, sans changer aucun horaire d'élève. Coût
 * calculé comme la paie (CommissionCalculationService) : chaque cours au tarif horaire du moniteur qui le donne, plus
 * l'attente entre deux cours d'un même moniteur le même jour, au même tarif, arrondie au centime par attente.
 * Le chiffre d'affaires des cours (prix payé par les élèves) ne change pas : seul le coût des moniteurs bouge.
 *
 * Contraintes : seuls les moniteurs déjà présents ce jour-là, chacun sur un type de cours qu'il donne déjà ce jour-là ;
 * jamais deux cours en même temps pour un moniteur ; au plus N cours changent de moniteur (plafond du club) ; à coût
 * égal, l'élève garde son moniteur ; un cours refusé par le club, en attente ou déjà commencé ne bouge pas.
 *
 * Calcul exact (programmation dynamique sur les heures de début, état = fin du dernier cours de chaque moniteur),
 * déterministe, sans IA ni service externe. Rien n'est modifié sans le clic d'un responsable du club, changement par
 * changement (ou groupe de changements indissociables : sinon un moniteur aurait deux cours à la fois).
 */
class PlanningCompactionService
{
    /** Cours qui occupent un moniteur. Seuls les confirmés sont déplacés (les « en attente » ne sont pas payés). */
    public const ACTIVE_STATUSES = ['confirmed', 'pending'];

    public const MOVABLE_STATUS = 'confirmed';

    public const MAX_TEACHERS = 8;

    public const MAX_LESSONS = 150;

    /** Au-delà, le calcul est abandonné (journée trop grande) : aucune proposition plutôt qu'une approximation. */
    public const MAX_EXPANSIONS = 400000;

    public const REASON = 'Optimisation du planning (proposition)';

    /** Objectif « attente » (défaut, demande du 12/12) : moins d'attente payée ; « total » : coût total des moniteurs. */
    public const OBJECTIVE_WAIT = 'wait';

    public const OBJECTIVE_TOTAL = 'total';

    /** @var array<string, array{0:int, 1:?array}> */
    private array $memo = [];

    private bool $totalObjective = false;

    private int $expansions = 0;

    public function __construct(
        private readonly CommissionCalculationService $commission,
        private readonly LessonActionLogService $actionLogService,
        private readonly LessonMovementHistoryService $movementHistoryService,
        private readonly LessonEveReminderService $eveReminderService,
    ) {}

    /**
     * Cours du jour concernés : actifs, avec moniteur et heure de fin, hors jour de congé du club.
     *
     * @return Collection<int, Lesson>
     */
    public function lessonsForDay(Club $club, string $ymd): Collection
    {
        if (ClubClosureDay::clubIsClosedOn((int) $club->id, $ymd)) {
            return collect();
        }

        return Lesson::query()
            ->where('club_id', $club->id)
            ->whereDate('start_time', $ymd)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNotNull('teacher_id')
            ->whereNotNull('end_time')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Calcule la meilleure réorganisation du jour, sans rien enregistrer.
     *
     * @param  list<int>  $lockedLessonIds  cours qui gardent leur moniteur (refusés par le club)
     * @return array<string, mixed>
     */
    public function compute(Club $club, string $ymd, int $maxChanges, array $lockedLessonIds = []): array
    {
        $now = now()->getTimestamp();
        $locked = array_flip(array_map('intval', $lockedLessonIds));
        $items = $this->lessonsForDay($club, $ymd)->map(fn (Lesson $l) => [
            'lesson' => $l,
            'id' => (int) $l->id,
            'start' => Carbon::parse($l->start_time)->getTimestamp(),
            'end' => Carbon::parse($l->end_time)->getTimestamp(),
            'teacher_id' => (int) $l->teacher_id,
            'course_type_id' => (int) ($l->course_type_id ?? 0),
            'price' => (float) ($l->price ?? 0),
            'status' => (string) $l->status,
        ])->filter(fn ($i) => $i['end'] > $i['start'])->values()->all();
        foreach ($items as &$i) {
            $i['locked'] = isset($locked[$i['id']]) || $i['status'] !== self::MOVABLE_STATUS || $i['start'] <= $now;
        }
        unset($i);

        $rates = $this->ratesFor($club, $items);
        $original = array_map(fn ($i) => $i['teacher_id'], $items);
        $current = $this->cost($items, $original, $rates ?? []);
        $revenue = round(array_sum(array_map(fn ($i) => $i['status'] === self::MOVABLE_STATUS ? $i['price'] : 0, $items)), 2);
        $result = [
            'status' => PlanningCompactionProposal::STATUS_NO_GAIN,
            'lessons_count' => count($items),
            'revenue_amount' => $revenue,
            'current' => $current,
            'proposed' => $current,
            'changes' => [],
            'teachers' => [],
        ];

        $teacherIds = array_values(array_unique($original));
        sort($teacherIds);
        if ($maxChanges <= 0 || count($teacherIds) < 2 || $rates === null) {
            return $result;
        }
        if (count($teacherIds) > self::MAX_TEACHERS || count($items) > self::MAX_LESSONS) {
            $result['status'] = PlanningCompactionProposal::STATUS_TOO_COMPLEX;

            return $result;
        }

        try {
            $assignment = $this->solve($items, $teacherIds, $rates, $maxChanges);
        } catch (RuntimeException) {
            Log::info('Proposition de planning : journée trop grande, calcul abandonné', ['club_id' => $club->id, 'date' => $ymd]);
            $result['status'] = PlanningCompactionProposal::STATUS_TOO_COMPLEX;

            return $result;
        }
        if ($assignment === null) {
            return $result;
        }
        $proposed = $this->cost($items, $assignment, $rates);
        if ($proposed['total_cents'] >= $current['total_cents']) {
            return $result;
        }

        $changes = [];
        foreach ($items as $k => $item) {
            if ($assignment[$k] !== $item['teacher_id']) {
                $changes[$k] = [
                    'lesson_id' => $item['id'],
                    'start_time' => Carbon::parse($item['lesson']->start_time)->format('Y-m-d H:i:s'),
                    'end_time' => Carbon::parse($item['lesson']->end_time)->format('Y-m-d H:i:s'),
                    'from_teacher_id' => $item['teacher_id'],
                    'to_teacher_id' => $assignment[$k],
                ];
            }
        }
        $changes = $this->groupWithImpact($items, $original, $changes, $rates, $current);
        // Jamais un changement qui ne fait pas baisser le coût total (cours confié à un moniteur plus cher que
        // l'attente économisée) : il est retiré, et le reste de la proposition ne dépend pas de lui.
        $kept = array_values(array_filter($changes, fn (array $c) => $c['group_saving_cents'] > 0));
        if (count($kept) !== count($changes)) {
            $assignment = $original;
            $byLesson = array_column($kept, 'to_teacher_id', 'lesson_id');
            foreach ($items as $k => $item) {
                $assignment[$k] = $byLesson[$item['id']] ?? $item['teacher_id'];
            }
            $proposed = $this->cost($items, $assignment, $rates);
            if ($kept === [] || $proposed['total_cents'] >= $current['total_cents']) {
                return $result;
            }
            $changes = $kept;
        }

        $result['status'] = PlanningCompactionProposal::STATUS_PROPOSED;
        $result['proposed'] = $proposed;
        $result['changes'] = $changes;
        $result['teachers'] = $this->teacherEffects($items, $original, $assignment, $rates);

        return $result;
    }

    /**
     * Recalcule et enregistre la proposition du jour sur le planning actuel (refus et validations du club conservés).
     */
    public function propose(Club $club, string $ymd): PlanningCompactionProposal
    {
        $proposal = PlanningCompactionProposal::query()
            ->where('club_id', $club->id)
            ->whereDate('lesson_date', $ymd)
            ->first()
            ?? new PlanningCompactionProposal([
                'club_id' => $club->id, 'lesson_date' => $ymd, 'rejected_lesson_ids' => [], 'applied_lesson_ids' => [],
            ]);

        $maxChanges = (int) ($club->planning_compaction_max_changes ?? 3);
        $r = $this->compute($club, $ymd, $maxChanges, $proposal->rejected_lesson_ids ?? []);

        $proposal->fill([
            'status' => $r['status'],
            'max_changes' => $maxChanges,
            'lessons_count' => $r['lessons_count'],
            'revenue_amount' => $r['revenue_amount'],
            'current_lessons_pay_amount' => $r['current']['lessons_amount'],
            'current_gap_minutes' => $r['current']['wait_minutes'],
            'current_gap_amount' => $r['current']['wait_amount'],
            'proposed_lessons_pay_amount' => $r['proposed']['lessons_amount'],
            'proposed_gap_minutes' => $r['proposed']['wait_minutes'],
            'proposed_gap_amount' => $r['proposed']['wait_amount'],
            'reassignments' => $r['changes'],
            'teacher_effects' => $r['teachers'],
            'computed_at' => now(),
        ]);
        $proposal->save();

        return $proposal;
    }

    /**
     * Empreinte des changements en attente : un nouveau mail n'est envoyé que si elle change.
     */
    public function fingerprint(PlanningCompactionProposal $proposal): string
    {
        $parts = array_map(fn (array $c) => $c['lesson_id'].':'.$c['from_teacher_id'].'>'.$c['to_teacher_id'],
            $proposal->reassignments ?? []);
        sort($parts);

        return $parts === [] ? '' : sha1(implode('|', $parts));
    }

    /**
     * Valide un ou plusieurs groupes de changements (null = tous), puis recalcule la proposition sur le planning modifié.
     *
     * @param  list<int>|null  $groups
     * @return array{applied: int, notified: int}
     *
     * @throws PlanningCompactionException
     */
    public function apply(PlanningCompactionProposal $proposal, User $actor, ?array $groups = null): array
    {
        $changes = $proposal->reassignments ?? [];
        $wanted = $groups === null ? null : array_map('intval', $groups);
        $selected = array_values(array_filter($changes, fn (array $c) => $wanted === null || in_array((int) $c['group'], $wanted, true)));
        if ($selected === []) {
            throw new PlanningCompactionException(
                'Ce changement n’est plus proposé : la proposition a été mise à jour, rechargez la page.', 409);
        }

        $ymd = $proposal->lesson_date->format('Y-m-d');
        DB::transaction(function () use ($proposal, $actor, $selected, $ymd) {
            $lessons = Lesson::query()
                ->where('club_id', $proposal->club_id)
                ->whereIn('id', array_column($selected, 'lesson_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $newTeacherByLesson = [];
            foreach ($selected as $c) {
                $lesson = $lessons->get((int) $c['lesson_id']);
                if (! $lesson
                    || $lesson->status !== self::MOVABLE_STATUS
                    || (int) $lesson->teacher_id !== (int) $c['from_teacher_id']
                    || Carbon::parse($lesson->start_time)->format('Y-m-d H:i:s') !== $c['start_time']
                    || Carbon::parse($lesson->end_time)->format('Y-m-d H:i:s') !== $c['end_time']) {
                    throw new PlanningCompactionException(
                        'Le planning a changé depuis la proposition : rechargez la page pour voir la proposition à jour.', 409);
                }
                if (Carbon::parse($lesson->start_time)->lessThanOrEqualTo(now())) {
                    throw new PlanningCompactionException('Ce cours a déjà commencé : il ne peut plus changer de moniteur.', 422);
                }
                $newTeacherByLesson[(int) $lesson->id] = (int) $c['to_teacher_id'];
            }

            $this->assertNoOverlapAfter($proposal, $ymd, $newTeacherByLesson);

            foreach ($selected as $c) {
                $lesson = $lessons->get((int) $c['lesson_id']);
                $before = $this->movementHistoryService->snapshot($lesson);
                $lesson->teacher_id = (int) $c['to_teacher_id'];
                $lesson->save();

                $this->movementHistoryService->recordChange(
                    $lesson, $before, LessonMovementHistory::EVENT_TEACHER_REASSIGNED, $actor, 'club', 'single', null,
                    ['source' => 'planning_compaction', 'proposal_id' => $proposal->id],
                );
                $this->actionLogService->log($lesson, LessonActionLog::ACTION_UPDATED, $actor, 'club', meta: [
                    'update_scope' => 'single',
                    'old_teacher_id' => (int) $c['from_teacher_id'],
                    'reason' => self::REASON,
                    'source' => 'planning_compaction',
                    'proposal_id' => $proposal->id,
                ]);
            }

            $proposal->applied_lesson_ids = array_values(array_unique(array_merge(
                $proposal->applied_lesson_ids ?? [], array_map(fn ($c) => (int) $c['lesson_id'], $selected))));
            $proposal->applied_at = now();
            $proposal->applied_by_user_id = $actor->id;
            $proposal->save();
        });

        $notified = $this->notifyAfterReminders($proposal, $selected);
        $this->refreshSeenByClub($proposal);

        Log::info('Proposition de planning : changements validés', [
            'club_id' => $proposal->club_id, 'date' => $ymd, 'proposal_id' => $proposal->id,
            'applied' => count($selected), 'notified' => $notified,
        ]);

        return ['applied' => count($selected), 'notified' => $notified];
    }

    /**
     * Refuse un groupe : ses cours gardent leur moniteur et ne sont plus proposés ce jour-là.
     *
     * @throws PlanningCompactionException
     */
    public function reject(PlanningCompactionProposal $proposal, int $group): int
    {
        $ids = array_map(fn ($c) => (int) $c['lesson_id'],
            array_filter($proposal->reassignments ?? [], fn (array $c) => (int) $c['group'] === $group));
        if ($ids === []) {
            throw new PlanningCompactionException(
                'Ce changement n’est plus proposé : la proposition a été mise à jour, rechargez la page.', 409);
        }
        $proposal->rejected_lesson_ids = array_values(array_unique(array_merge($proposal->rejected_lesson_ids ?? [], $ids)));
        $proposal->save();
        $this->refreshSeenByClub($proposal);

        return count($ids);
    }

    /**
     * Après une action du club sur la page, la proposition recalculée est celle qu'il a sous les yeux : pas de mail pour elle.
     */
    public function refreshSeenByClub(PlanningCompactionProposal $proposal): PlanningCompactionProposal
    {
        $club = Club::findOrFail($proposal->club_id);
        $fresh = $this->propose($club, $proposal->lesson_date->format('Y-m-d'));
        if ($fresh->mailed_fingerprint !== null) {
            $fresh->mailed_fingerprint = $this->fingerprint($fresh);
            $fresh->save();
        }

        return $fresh;
    }

    /**
     * Heure du premier cours du jour (fin de la période de proposition et de renvoi des mails), ou null.
     */
    public function firstLessonStart(Club $club, string $ymd): ?Carbon
    {
        $first = $this->lessonsForDay($club, $ymd)->first();

        return $first ? Carbon::parse($first->start_time) : null;
    }

    /**
     * Rappels de la veille déjà partis (21:30 la veille) : les personnes concernées doivent recevoir la mise à jour.
     */
    public function remindersAlreadySent(string $ymd): bool
    {
        $time = (string) config('bookyourcoach.planning_compaction.eve_reminders_at', '21:30');

        return now()->greaterThanOrEqualTo(Carbon::parse($ymd.' '.$time, LessonCalendarDate::timezone())->subDay());
    }

    /**
     * Lignes lisibles de la proposition (mail, page de validation) : heure, élève(s), moniteur actuel → proposé, impact.
     *
     * @return list<array<string, mixed>>
     */
    public function describe(PlanningCompactionProposal $proposal): array
    {
        $changes = $proposal->reassignments ?? [];
        if ($changes === []) {
            return [];
        }
        $lessons = Lesson::query()
            ->where('club_id', $proposal->club_id)
            ->whereIn('id', array_column($changes, 'lesson_id'))
            ->with(['student:id,first_name,last_name,user_id', 'student.user:id,name', 'students:id,first_name,last_name,user_id', 'students.user:id,name'])
            ->get()
            ->keyBy('id');
        $names = $this->teacherNames($proposal->club_id, array_merge(array_column($changes, 'from_teacher_id'), array_column($changes, 'to_teacher_id')));

        $rows = [];
        foreach ($changes as $c) {
            $lesson = $lessons->get((int) $c['lesson_id']);
            $students = collect([$lesson?->student])->merge($lesson?->students ?? [])
                ->filter()->unique('id')
                ->map(fn ($s) => trim(($s->first_name ?? '').' '.($s->last_name ?? '')) ?: ($s->user?->name ?? 'Élève'))
                ->implode(', ');
            $rows[] = [
                'lesson_id' => (int) $c['lesson_id'],
                'group' => (int) $c['group'],
                'time' => Carbon::parse($c['start_time'])->format('H:i').'–'.Carbon::parse($c['end_time'])->format('H:i'),
                'starts_at' => Carbon::parse($c['start_time'])->format('Y-m-d H:i'),
                'students' => $students !== '' ? $students : 'Élève',
                'from_teacher' => $names[(int) $c['from_teacher_id']] ?? 'Moniteur',
                'to_teacher' => $names[(int) $c['to_teacher_id']] ?? 'Moniteur',
                'group_saving' => round(((int) $c['group_saving_cents']) / 100, 2),
                'group_wait_delta' => round(((int) $c['group_wait_delta_cents']) / 100, 2),
                'group_lessons_delta' => round(((int) $c['group_lessons_delta_cents']) / 100, 2),
                'group_wait_minutes_delta' => (int) $c['group_wait_minutes_delta'],
            ];
        }
        usort($rows, fn ($a, $b) => [$a['time'], $a['lesson_id']] <=> [$b['time'], $b['lesson_id']]);

        return $rows;
    }

    /**
     * Effet par moniteur (présence, attente, coût) avant / après tous les changements proposés, avec les noms.
     *
     * @return list<array<string, mixed>>
     */
    public function describeTeachers(PlanningCompactionProposal $proposal): array
    {
        $effects = $proposal->teacher_effects ?? [];
        $names = $this->teacherNames($proposal->club_id, array_column($effects, 'teacher_id'));

        return array_map(fn (array $e) => $e + ['name' => $names[(int) $e['teacher_id']] ?? 'Moniteur'], $effects);
    }

    /**
     * Coût d'une affectation, au calcul de la paie : cours (durée × tarif du moniteur) + attente entre deux cours d'un
     * même moniteur (depuis la fin réelle d'occupation, minutes entières, arrondi au centime par attente).
     *
     * @param  array<int, int>  $assign  moniteur de chaque cours (même index que $items)
     * @param  array<int, float>  $rates
     * @return array{lessons_cents: int, wait_cents: int, wait_minutes: int, total_cents: int, lessons_amount: float, wait_amount: float, total_amount: float}
     */
    public function cost(array $items, array $assign, array $rates): array
    {
        $byTeacher = [];
        $lessonsCents = 0;
        foreach ($items as $k => $i) {
            $t = $assign[$k];
            $byTeacher[$t][] = [$i['start'], $i['end']];
            if ($i['status'] === self::MOVABLE_STATUS) {
                $lessonsCents += $this->payCents(intdiv($i['end'] - $i['start'], 60), (float) ($rates[$t] ?? 0));
            }
        }
        $waitMinutes = 0;
        $waitCents = 0;
        foreach ($byTeacher as $t => $intervals) {
            usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
            $prevEnd = null;
            foreach ($intervals as [$s, $e]) {
                if ($prevEnd !== null && $s > $prevEnd) {
                    $gap = intdiv($s - $prevEnd, 60);
                    $waitMinutes += $gap;
                    $waitCents += $this->payCents($gap, (float) ($rates[$t] ?? 0));
                }
                $prevEnd = $prevEnd === null ? $e : max($prevEnd, $e);
            }
        }

        return [
            'lessons_cents' => $lessonsCents,
            'wait_cents' => $waitCents,
            'wait_minutes' => $waitMinutes,
            'total_cents' => $lessonsCents + $waitCents,
            'lessons_amount' => round($lessonsCents / 100, 2),
            'wait_amount' => round($waitCents / 100, 2),
            'total_amount' => round(($lessonsCents + $waitCents) / 100, 2),
        ];
    }

    private function payCents(int $minutes, float $rate): int
    {
        return $minutes > 0 && $rate > 0 ? (int) round($rate * $minutes / 60 * 100) : 0;
    }

    /**
     * Groupes de changements indissociables (un moniteur reprend un cours au moment où il en cède un autre) et impact de
     * chaque groupe appliqué seul. Un groupe qui ne rapporte rien seul est fusionné avec ceux des mêmes moniteurs.
     *
     * @param  array<int, array<string, mixed>>  $changes  indexés comme $items
     * @return list<array<string, mixed>>
     */
    private function groupWithImpact(array $items, array $original, array $changes, array $rates, array $current): array
    {
        $keys = array_keys($changes);
        $uf = new UnionFind($keys);
        foreach ($changes as $k => $c) {
            foreach ($items as $m => $other) {
                if ($m !== $k && isset($changes[$m]) && $original[$m] === $c['to_teacher_id']
                    && $other['start'] < $items[$k]['end'] && $items[$k]['start'] < $other['end']) {
                    $uf->union($k, $m);
                }
            }
        }

        for ($round = 0; $round < count($keys); $round++) {
            $groups = [];
            foreach ($keys as $k) {
                $groups[$uf->find($k)][] = $k;
            }
            $impacts = [];
            $merged = false;
            foreach ($groups as $root => $members) {
                $assign = $original;
                foreach ($members as $k) {
                    $assign[$k] = $changes[$k]['to_teacher_id'];
                }
                $after = $this->cost($items, $assign, $rates);
                $impacts[$root] = [$after, $members];
                if ($after['total_cents'] >= $current['total_cents'] && count($groups) > 1) {
                    $teachers = [];
                    foreach ($members as $k) {
                        $teachers[$changes[$k]['from_teacher_id']] = true;
                        $teachers[$changes[$k]['to_teacher_id']] = true;
                    }
                    foreach ($groups as $otherRoot => $otherMembers) {
                        if ($otherRoot === $root) {
                            continue;
                        }
                        foreach ($otherMembers as $k) {
                            if (isset($teachers[$changes[$k]['from_teacher_id']]) || isset($teachers[$changes[$k]['to_teacher_id']])) {
                                $uf->union($root, $otherRoot);
                                $merged = true;
                                break 2;
                            }
                        }
                    }
                }
            }
            if (! $merged) {
                break;
            }
        }

        $out = [];
        foreach ($impacts as [$after, $members]) {
            $groupId = min(array_map(fn ($k) => $changes[$k]['lesson_id'], $members));
            foreach ($members as $k) {
                $out[] = $changes[$k] + [
                    'group' => $groupId,
                    'group_saving_cents' => $current['total_cents'] - $after['total_cents'],
                    'group_wait_delta_cents' => $after['wait_cents'] - $current['wait_cents'],
                    'group_lessons_delta_cents' => $after['lessons_cents'] - $current['lessons_cents'],
                    'group_wait_minutes_delta' => $after['wait_minutes'] - $current['wait_minutes'],
                ];
            }
        }
        usort($out, fn ($a, $b) => [$a['start_time'], $a['lesson_id']] <=> [$b['start_time'], $b['lesson_id']]);

        return $out;
    }

    /**
     * @return list<array{teacher_id: int, before: array<string, mixed>, after: array<string, mixed>}>
     */
    private function teacherEffects(array $items, array $original, array $assignment, array $rates): array
    {
        $out = [];
        foreach (array_unique(array_merge($original, $assignment)) as $tid) {
            $before = $this->teacherDay($items, $original, (int) $tid, $rates);
            $after = $this->teacherDay($items, $assignment, (int) $tid, $rates);
            if ($before == $after) {
                continue;
            }
            $out[] = ['teacher_id' => (int) $tid, 'before' => $before, 'after' => $after];
        }
        usort($out, fn ($a, $b) => $a['teacher_id'] <=> $b['teacher_id']);

        return $out;
    }

    /**
     * @return array{lessons: int, from: ?string, to: ?string, wait_minutes: int, cost: float}
     */
    private function teacherDay(array $items, array $assign, int $tid, array $rates): array
    {
        $mine = [];
        $mineAssign = [];
        foreach ($items as $k => $i) {
            if ($assign[$k] === $tid) {
                $mine[] = $i;
                $mineAssign[] = $tid;
            }
        }
        if ($mine === []) {
            return ['lessons' => 0, 'from' => null, 'to' => null, 'wait_minutes' => 0, 'cost' => 0.0];
        }
        $c = $this->cost($mine, $mineAssign, $rates);
        $tz = LessonCalendarDate::timezone();

        return [
            'lessons' => count($mine),
            'from' => Carbon::createFromTimestamp(min(array_column($mine, 'start')), $tz)->format('H:i'),
            'to' => Carbon::createFromTimestamp(max(array_column($mine, 'end')), $tz)->format('H:i'),
            'wait_minutes' => $c['wait_minutes'],
            'cost' => $c['total_amount'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function teacherNames(int $clubId, array $teacherIds): array
    {
        return Teacher::query()->whereIn('id', array_unique(array_map('intval', $teacherIds)))->with('user:id,name')->get()
            ->mapWithKeys(fn (Teacher $t) => [(int) $t->id => $t->user?->name ?? ('Moniteur #'.$t->id)])
            ->all();
    }

    /**
     * Tarif horaire de chaque moniteur du jour (celui de la paie). Tarif inconnu : moyenne des tarifs connus du jour.
     *
     * @return array<int, float>|null null si aucun tarif connu
     */
    private function ratesFor(Club $club, array $items): ?array
    {
        $rates = [];
        $teachers = Teacher::query()->with('clubs')->whereIn('id', array_unique(array_column($items, 'teacher_id')))->get();
        foreach ($teachers as $teacher) {
            $rate = $this->commission->effectiveHourlyRateForTeacherInClub($teacher, (int) $club->id);
            if ($rate !== null) {
                $rates[(int) $teacher->id] = $rate;
            }
        }
        if ($rates === []) {
            return null;
        }
        $avg = array_sum($rates) / count($rates);
        foreach (array_unique(array_column($items, 'teacher_id')) as $tid) {
            $rates[$tid] ??= round($avg, 2);
        }

        return $rates;
    }

    /**
     * Programmation dynamique exacte. Renvoie le moniteur proposé pour chaque cours (même index que $items).
     *
     * @return array<int, int>|null
     */
    private function solve(array $items, array $teacherIds, array $rates, int $maxChanges): ?array
    {
        $tIndex = array_flip($teacherIds);
        $typesByTeacher = [];
        foreach ($items as $i) {
            $typesByTeacher[$tIndex[$i['teacher_id']]][$i['course_type_id']] = true;
        }

        // Groupes de cours qui commencent à la même heure ; dans un groupe, classes de cours interchangeables
        // (même fin, même type, déplaçables) : on choisit un ensemble de moniteurs par classe, pas une permutation.
        // Un cours bloqué forme sa propre classe, réservée à son moniteur.
        $groups = [];
        foreach ($items as $k => $i) {
            $classKey = $i['locked'] ? 'L'.$i['id'] : $i['end'].':'.$i['course_type_id'];
            $groups[$i['start']][$classKey][] = $k;
        }
        ksort($groups);
        $plan = [];
        foreach ($groups as $start => $classes) {
            $cls = [];
            foreach ($classes as $classKey => $lessonKeys) {
                $first = $items[$lessonKeys[0]];
                $eligible = [];
                if ($first['locked']) {
                    $eligible = [$tIndex[$first['teacher_id']]];
                } else {
                    foreach ($teacherIds as $ti => $tid) {
                        if (isset($typesByTeacher[$ti][$first['course_type_id']])) {
                            $eligible[] = $ti;
                        }
                    }
                }
                $origCount = [];
                foreach ($lessonKeys as $lk) {
                    $oti = $tIndex[$items[$lk]['teacher_id']];
                    $origCount[$oti] = ($origCount[$oti] ?? 0) + 1;
                }
                $cls[] = [
                    'keys' => $lessonKeys,
                    'end' => $first['end'],
                    'minutes' => intdiv($first['end'] - $first['start'], 60),
                    'paid' => $first['status'] === self::MOVABLE_STATUS,
                    'eligible' => $eligible,
                    'orig' => $origCount,
                ];
            }
            $plan[] = ['start' => $start, 'classes' => $cls];
        }

        $rateByIndex = array_map(fn ($tid) => (float) $rates[$tid], $teacherIds);
        $this->memo = [];
        $this->expansions = 0;
        $this->totalObjective = config('bookyourcoach.planning_compaction.objective', self::OBJECTIVE_WAIT) === self::OBJECTIVE_TOTAL;
        $initial = array_fill(0, count($teacherIds), -1);
        [$best] = $this->best(0, $initial, 0, $plan, $rateByIndex, $maxChanges);
        if ($best >= PHP_INT_MAX) {
            return null;
        }

        // Reconstitution : à chaque groupe, l'élève garde son moniteur s'il fait partie des moniteurs retenus.
        $assignment = [];
        $state = $initial;
        $changes = 0;
        foreach ($plan as $g => $group) {
            $choice = $this->memo[$this->key($g, $state, $changes)][1];
            foreach ($group['classes'] as $c => $class) {
                $chosen = $choice[$c];
                $keepPool = $chosen;
                $toPlace = [];
                foreach ($class['keys'] as $lk) {
                    $oti = $tIndex[$items[$lk]['teacher_id']];
                    $pos = array_search($oti, $keepPool, true);
                    if ($pos !== false) {
                        $assignment[$lk] = $teacherIds[$oti];
                        unset($keepPool[$pos]);
                    } else {
                        $toPlace[] = $lk;
                    }
                }
                $keepPool = array_values($keepPool);
                foreach ($toPlace as $n => $lk) {
                    $assignment[$lk] = $teacherIds[$keepPool[$n]];
                    $changes++;
                }
                foreach ($chosen as $ti) {
                    $state[$ti] = $class['end'];
                }
            }
        }
        ksort($assignment);

        return $assignment;
    }

    /**
     * @return array{0:int, 1:?array} [objectif (voir score()), choix par classe]
     */
    private function best(int $g, array $lastEnd, int $changes, array $plan, array $rates, int $maxChanges): array
    {
        if ($g === count($plan)) {
            return [0, null];
        }
        $key = $this->key($g, $lastEnd, $changes);
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        if (++$this->expansions > self::MAX_EXPANSIONS) {
            throw new RuntimeException('too_complex');
        }

        $start = $plan[$g]['start'];
        $bestValue = PHP_INT_MAX;
        $bestChoice = null;
        $this->enumerateClasses($plan[$g]['classes'], 0, [], [], $start, $lastEnd, $rates,
            function (array $choice, int $waitCents, int $lessonCents, int $deltaChanges, array $newLastEnd) use (&$bestValue, &$bestChoice, $g, $changes, $plan, $rates, $maxChanges) {
                if ($changes + $deltaChanges > $maxChanges) {
                    return;
                }
                [$sub] = $this->best($g + 1, $newLastEnd, $changes + $deltaChanges, $plan, $rates, $maxChanges);
                if ($sub >= PHP_INT_MAX) {
                    return;
                }
                $value = $this->score($waitCents, $lessonCents, $deltaChanges) + $sub;
                if ($value < $bestValue) {
                    $bestValue = $value;
                    $bestChoice = $choice;
                }
            });

        return $this->memo[$key] = [$bestValue, $bestChoice];
    }

    /**
     * Objectif additif d'un choix. « attente » : d'abord l'attente payée, puis le moins de changements, puis le coût des
     * cours ; « total » : d'abord le coût total (attente + cours), puis le moins de changements.
     */
    private function score(int $waitCents, int $lessonCents, int $changes): int
    {
        return $this->totalObjective
            ? ($waitCents + $lessonCents) * 1000 + $changes
            : $waitCents * 1_000_000_000 + $changes * 1_000_000 + $lessonCents;
    }

    private function enumerateClasses(array $classes, int $c, array $used, array $choice, int $start, array $lastEnd, array $rates, callable $emit, int $waitCents = 0, int $lessonCents = 0, int $deltaChanges = 0): void
    {
        if ($c === count($classes)) {
            $emit($choice, $waitCents, $lessonCents, $deltaChanges, $lastEnd);

            return;
        }
        $class = $classes[$c];
        $free = array_values(array_filter($class['eligible'], fn ($ti) => ! isset($used[$ti]) && $lastEnd[$ti] <= $start));
        $need = count($class['keys']);
        foreach ($this->combinations($free, $need) as $combo) {
            $addWait = 0;
            $addLessons = 0;
            $kept = 0;
            $newLastEnd = $lastEnd;
            $newUsed = $used;
            foreach ($combo as $ti) {
                if ($lastEnd[$ti] >= 0 && $lastEnd[$ti] < $start) {
                    $addWait += $this->payCents(intdiv($start - $lastEnd[$ti], 60), $rates[$ti]);
                }
                if ($class['paid']) {
                    $addLessons += $this->payCents($class['minutes'], $rates[$ti]);
                }
                $kept += min(1, $class['orig'][$ti] ?? 0);
                $newLastEnd[$ti] = $class['end'];
                $newUsed[$ti] = true;
            }
            $newChoice = $choice;
            $newChoice[$c] = $combo;
            $this->enumerateClasses($classes, $c + 1, $newUsed, $newChoice, $start, $newLastEnd, $rates, $emit,
                $waitCents + $addWait, $lessonCents + $addLessons, $deltaChanges + ($need - $kept));
        }
    }

    /**
     * @return \Generator<list<int>>
     */
    private function combinations(array $pool, int $k, int $from = 0): \Generator
    {
        if ($k === 0) {
            yield [];

            return;
        }
        for ($i = $from; $i <= count($pool) - $k; $i++) {
            foreach ($this->combinations($pool, $k - 1, $i + 1) as $rest) {
                yield array_merge([$pool[$i]], $rest);
            }
        }
    }

    private function key(int $g, array $lastEnd, int $changes): string
    {
        return $g.'|'.implode(',', $lastEnd).'|'.$changes;
    }

    /**
     * Après application, aucun moniteur concerné ne doit avoir deux cours qui se chevauchent ce jour-là.
     *
     * @param  array<int, int>  $newTeacherByLesson
     */
    private function assertNoOverlapAfter(PlanningCompactionProposal $proposal, string $ymd, array $newTeacherByLesson): void
    {
        $day = Lesson::query()
            ->where('club_id', $proposal->club_id)
            ->whereDate('start_time', $ymd)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNotNull('teacher_id')
            ->get(['id', 'teacher_id', 'start_time', 'end_time']);

        $touched = array_unique(array_values($newTeacherByLesson));
        $byTeacher = [];
        foreach ($day as $l) {
            $tid = $newTeacherByLesson[(int) $l->id] ?? (int) $l->teacher_id;
            if (! in_array($tid, $touched, true)) {
                continue;
            }
            $s = Carbon::parse($l->start_time)->getTimestamp();
            $e = $l->end_time ? Carbon::parse($l->end_time)->getTimestamp() : $s + 20 * 60;
            $byTeacher[$tid][] = [$s, $e];
        }
        foreach ($byTeacher as $intervals) {
            usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($i = 1; $i < count($intervals); $i++) {
                if ($intervals[$i][0] < $intervals[$i - 1][1]) {
                    throw new PlanningCompactionException(
                        'Ce changement ferait donner deux cours en même temps à un moniteur : rechargez la page.', 409);
                }
            }
        }
    }

    /**
     * Changements validés après les rappels de la veille : les moniteurs (ancien et nouveau) et les élèves concernés
     * reçoivent leur programme du jour à jour, marqué « Modification ».
     *
     * @param  list<array<string, mixed>>  $applied
     */
    private function notifyAfterReminders(PlanningCompactionProposal $proposal, array $applied): int
    {
        $ymd = $proposal->lesson_date->format('Y-m-d');
        if (! $this->remindersAlreadySent($ymd)) {
            return 0;
        }
        $club = Club::find($proposal->club_id);
        if (! $club) {
            return 0;
        }
        $teacherIds = [];
        foreach ($applied as $c) {
            $teacherIds[(int) $c['from_teacher_id']] = true;
            $teacherIds[(int) $c['to_teacher_id']] = true;
        }
        $lessonIds = array_flip(array_map(fn ($c) => (int) $c['lesson_id'], $applied));
        $day = Carbon::parse($ymd, LessonCalendarDate::timezone());
        $plan = $this->eveReminderService->buildDay($club, $day);
        $dateLabel = $day->copy()->locale('fr')->isoFormat('dddd D MMMM');

        $sent = 0;
        foreach ($plan['teachers'] as $t) {
            if (isset($teacherIds[(int) $t['teacher_id']])) {
                $sent += (int) $this->send($t['email'], new TeacherEveReminderMail($club->name, $dateLabel, $t, true));
            }
        }
        // L'ancien moniteur qui n'a plus aucun cours ce jour-là ne figure plus dans le plan : message dédié.
        $stillTeaching = array_flip(array_map(fn ($t) => (int) $t['teacher_id'], $plan['teachers']));
        foreach (array_keys($teacherIds) as $tid) {
            if (! isset($stillTeaching[$tid])) {
                $teacher = Teacher::with('user')->find($tid);
                if ($teacher?->user?->email) {
                    $sent += (int) $this->send($teacher->user->email, new TeacherEveReminderMail($club->name, $dateLabel, [
                        'teacher_id' => $tid, 'email' => $teacher->user->email, 'name' => $teacher->user->name,
                        'opens_alone' => false, 'lessons' => [],
                    ], true));
                }
            }
        }
        foreach ($plan['students'] as $s) {
            $concerned = array_filter($s['lessons'], fn ($l) => isset($lessonIds[(int) $l['lesson_id']]));
            if ($concerned !== []) {
                $sent += (int) $this->send($s['email'], new StudentEveReminderMail($club->name, $dateLabel, $s, true));
            }
        }

        return $sent;
    }

    private function send(string $email, \Illuminate\Mail\Mailable $mail): bool
    {
        try {
            Mail::to($email)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::error('Proposition de planning : mise à jour non envoyée', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
