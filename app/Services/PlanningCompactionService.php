<?php

namespace App\Services;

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
use RuntimeException;

/**
 * Proposition de planning de la veille (Q593, Q594 du 12/12/2026).
 *
 * Objectif : réduire l'attente payée des moniteurs (la paie rémunère tout intervalle entre deux cours d'un même moniteur
 * le même jour, au tarif horaire du moniteur, sans plafond : CommissionCalculationService::applyInterLessonGapCompensation).
 *
 * Contraintes : aucun horaire ne change ; seuls les moniteurs déjà présents ce jour-là sont mobilisés, chacun seulement sur
 * le type de cours qu'il donne déjà ce jour-là ; jamais deux cours en même temps pour un moniteur ; au plus N cours
 * changent de moniteur (plafond du club) ; à attente égale, l'élève garde son moniteur.
 *
 * Calcul exact (programmation dynamique sur les heures de début, état = heure de fin du dernier cours de chaque moniteur),
 * déterministe, sans IA ni service externe. Rien n'est modifié sans le clic d'un responsable du club.
 */
class PlanningCompactionService
{
    public const ACTIVE_STATUSES = ['confirmed', 'pending'];

    public const MAX_TEACHERS = 8;

    public const MAX_LESSONS = 150;

    /** Au-delà, le calcul est abandonné (journée trop grande) : aucune proposition plutôt qu'une approximation. */
    public const MAX_EXPANSIONS = 400000;

    public const REASON = 'Optimisation du planning (proposition de la veille)';

    /** @var array<string, array{0:int, 1:?array}> */
    private array $memo = [];

    private int $expansions = 0;

    public function __construct(
        private readonly CommissionCalculationService $commission,
        private readonly LessonActionLogService $actionLogService,
        private readonly LessonMovementHistoryService $movementHistoryService,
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
            ->with(['teacher.user:id,name', 'teacher.clubs', 'student:id,first_name,last_name', 'students:id,first_name,last_name'])
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Calcule la meilleure réorganisation du jour, sans rien enregistrer.
     *
     * @return array{status: string, lessons_count: int, current: array{minutes: int, amount: float}, proposed: array{minutes: int, amount: float}, changes: list<array<string, mixed>>}
     */
    public function compute(Club $club, string $ymd, int $maxChanges): array
    {
        $lessons = $this->lessonsForDay($club, $ymd)->values();
        $items = $lessons->map(fn (Lesson $l) => [
            'lesson' => $l,
            'start' => Carbon::parse($l->start_time)->getTimestamp(),
            'end' => Carbon::parse($l->end_time)->getTimestamp(),
            'teacher_id' => (int) $l->teacher_id,
            'course_type_id' => (int) ($l->course_type_id ?? 0),
        ])->filter(fn ($i) => $i['end'] > $i['start'])->values()->all();

        $rates = $this->ratesFor($club, $items);
        $current = $this->gapCost(array_map(fn ($i) => [$i['teacher_id'], $i['start'], $i['end']], $items), $rates);
        $result = [
            'status' => PlanningCompactionProposal::STATUS_NO_GAIN,
            'lessons_count' => count($items),
            'current' => $current,
            'proposed' => $current,
            'changes' => [],
        ];

        $teacherIds = array_values(array_unique(array_column($items, 'teacher_id')));
        sort($teacherIds);
        if ($maxChanges <= 0 || count($teacherIds) < 2 || $current['minutes'] === 0 || $rates === null) {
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

        $proposed = $this->gapCost(array_map(fn ($i, $k) => [$assignment[$k], $i['start'], $i['end']], $items, array_keys($items)), $rates);
        if ($proposed['cents'] >= $current['cents']) {
            return $result;
        }

        $uf = new UnionFind($teacherIds);
        $changes = [];
        foreach ($items as $k => $item) {
            if ($assignment[$k] === $item['teacher_id']) {
                continue;
            }
            $uf->union($item['teacher_id'], $assignment[$k]);
            $changes[] = [
                'lesson_id' => (int) $item['lesson']->id,
                'start_time' => Carbon::parse($item['lesson']->start_time)->format('Y-m-d H:i:s'),
                'end_time' => Carbon::parse($item['lesson']->end_time)->format('Y-m-d H:i:s'),
                'from_teacher_id' => $item['teacher_id'],
                'to_teacher_id' => $assignment[$k],
            ];
        }
        // Groupes indépendants : les changements qui touchent les mêmes moniteurs s'appliquent ensemble (sinon chevauchement).
        foreach ($changes as &$change) {
            $change['group'] = $uf->find($change['from_teacher_id']);
            $change['applied_at'] = null;
            $change['applied_by_user_id'] = null;
        }
        unset($change);

        $result['status'] = PlanningCompactionProposal::STATUS_PROPOSED;
        $result['proposed'] = $proposed;
        $result['changes'] = $changes;

        return $result;
    }

    /**
     * Calcule et enregistre la proposition du jour. Une proposition déjà appliquée (même en partie) n'est pas recalculée.
     */
    public function propose(Club $club, string $ymd): PlanningCompactionProposal
    {
        $existing = PlanningCompactionProposal::query()
            ->where('club_id', $club->id)
            ->whereDate('lesson_date', $ymd)
            ->first();
        if ($existing && in_array($existing->status, [PlanningCompactionProposal::STATUS_APPLIED, PlanningCompactionProposal::STATUS_PARTIALLY_APPLIED], true)) {
            return $existing;
        }

        $maxChanges = (int) ($club->planning_compaction_max_changes ?? 3);
        $r = $this->compute($club, $ymd, $maxChanges);

        $proposal = $existing ?? new PlanningCompactionProposal(['club_id' => $club->id, 'lesson_date' => $ymd]);
        $proposal->fill([
            'status' => $r['status'],
            'max_changes' => $maxChanges,
            'lessons_count' => $r['lessons_count'],
            'current_gap_minutes' => $r['current']['minutes'],
            'current_gap_amount' => $r['current']['amount'],
            'proposed_gap_minutes' => $r['proposed']['minutes'],
            'proposed_gap_amount' => $r['proposed']['amount'],
            'reassignments' => $r['changes'],
            'computed_at' => now(),
        ]);
        $proposal->save();

        return $proposal;
    }

    /**
     * Lignes lisibles de la proposition (mail, panneau du planning) : heure, élève(s), moniteur actuel → proposé.
     *
     * @return list<array{lesson_id: int, group: int, time: string, students: string, from_teacher: string, to_teacher: string, applied: bool}>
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
        $teacherIds = array_unique(array_merge(array_column($changes, 'from_teacher_id'), array_column($changes, 'to_teacher_id')));
        $teachers = Teacher::query()->whereIn('id', $teacherIds)->with('user:id,name')->get()->keyBy('id');
        $teacherName = fn (int $id) => $teachers->get($id)?->user?->name ?? ('Moniteur #'.$id);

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
                'students' => $students !== '' ? $students : 'Élève',
                'from_teacher' => $teacherName((int) $c['from_teacher_id']),
                'to_teacher' => $teacherName((int) $c['to_teacher_id']),
                'applied' => ! empty($c['applied_at']),
            ];
        }
        usort($rows, fn ($a, $b) => [$a['time'], $a['lesson_id']] <=> [$b['time'], $b['lesson_id']]);

        return $rows;
    }

    /**
     * Dernier moment pour appliquer : avant les rappels de la veille (21:30), qui donnent le moniteur aux élèves et
     * aux moniteurs. Passé ce délai, le club modifie le cours à la main.
     */
    public function applyDeadline(PlanningCompactionProposal $proposal): Carbon
    {
        $tz = LessonCalendarDate::timezone();
        $time = (string) config('bookyourcoach.planning_compaction.apply_deadline', '21:25');

        return Carbon::parse($proposal->lesson_date->format('Y-m-d').' '.$time, $tz)->subDay();
    }

    /**
     * Applique tout ou partie de la proposition (par groupe de changements liés).
     *
     * @param  list<int>|null  $groups  null = tous les changements restants
     * @return array{applied: int}
     *
     * @throws PlanningCompactionException
     */
    public function apply(PlanningCompactionProposal $proposal, User $actor, ?array $groups = null): array
    {
        if (now()->greaterThanOrEqualTo($this->applyDeadline($proposal))) {
            throw new PlanningCompactionException(
                'Trop tard : les rappels de la veille sont partis ou vont partir. Modifiez les cours à la main si besoin.', 422);
        }
        if (! in_array($proposal->status, [PlanningCompactionProposal::STATUS_PROPOSED, PlanningCompactionProposal::STATUS_PARTIALLY_APPLIED], true)) {
            throw new PlanningCompactionException('Aucun changement à appliquer pour cette journée.', 422);
        }

        $changes = $proposal->reassignments ?? [];
        $selected = array_keys(array_filter($changes, fn (array $c) => empty($c['applied_at'])
            && ($groups === null || in_array((int) $c['group'], array_map('intval', $groups), true))));
        if ($selected === []) {
            throw new PlanningCompactionException('Aucun changement sélectionné.', 422);
        }

        $ymd = $proposal->lesson_date->format('Y-m-d');
        $applied = DB::transaction(function () use ($proposal, $actor, $changes, $selected, $ymd) {
            $lessonIds = array_map(fn ($k) => (int) $changes[$k]['lesson_id'], $selected);
            /** @var Collection<int, Lesson> $lessons */
            $lessons = Lesson::query()
                ->where('club_id', $proposal->club_id)
                ->whereIn('id', $lessonIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $newTeacherByLesson = [];
            foreach ($selected as $k) {
                $c = $changes[$k];
                $lesson = $lessons->get((int) $c['lesson_id']);
                if (! $lesson
                    || ! in_array($lesson->status, self::ACTIVE_STATUSES, true)
                    || (int) $lesson->teacher_id !== (int) $c['from_teacher_id']
                    || Carbon::parse($lesson->start_time)->format('Y-m-d H:i:s') !== $c['start_time']
                    || Carbon::parse($lesson->end_time)->format('Y-m-d H:i:s') !== $c['end_time']) {
                    throw new PlanningCompactionException(
                        'Le planning a changé depuis la proposition : recalculez-la avant de l’appliquer.', 409);
                }
                $newTeacherByLesson[(int) $lesson->id] = (int) $c['to_teacher_id'];
            }

            $this->assertNoOverlapAfter($proposal, $ymd, $newTeacherByLesson);

            foreach ($selected as $k) {
                $c = $changes[$k];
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

                $changes[$k]['applied_at'] = now()->toDateTimeString();
                $changes[$k]['applied_by_user_id'] = (int) $actor->id;
            }

            $remaining = array_filter($changes, fn (array $c) => empty($c['applied_at']));
            $proposal->reassignments = $changes;
            $proposal->status = $remaining === []
                ? PlanningCompactionProposal::STATUS_APPLIED
                : PlanningCompactionProposal::STATUS_PARTIALLY_APPLIED;
            $proposal->applied_at = now();
            $proposal->applied_by_user_id = $actor->id;
            $proposal->save();

            return count($selected);
        });

        Log::info('Proposition de planning appliquée', [
            'club_id' => $proposal->club_id, 'date' => $ymd, 'proposal_id' => $proposal->id, 'applied' => $applied,
        ]);

        return ['applied' => $applied];
    }

    /**
     * Attente payée d'une affectation, au calcul de la paie : intervalle entre la fin réelle d'occupation et le cours
     * suivant du même moniteur, en minutes entières, au tarif horaire du moniteur, arrondi au centime par intervalle.
     *
     * @param  list<array{0:int, 1:int, 2:int}>  $assign  [teacher_id, début, fin] (timestamps)
     * @param  array<int, float>  $rates
     * @return array{minutes: int, amount: float, cents: int}
     */
    public function gapCost(array $assign, ?array $rates): array
    {
        $byTeacher = [];
        foreach ($assign as [$t, $s, $e]) {
            $byTeacher[$t][] = [$s, $e];
        }
        $minutes = 0;
        $cents = 0;
        foreach ($byTeacher as $t => $intervals) {
            usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
            $prevEnd = null;
            foreach ($intervals as [$s, $e]) {
                if ($prevEnd !== null && $s > $prevEnd) {
                    $gap = intdiv($s - $prevEnd, 60);
                    $minutes += $gap;
                    $cents += $this->gapCents($gap, (float) ($rates[$t] ?? 0));
                }
                $prevEnd = $prevEnd === null ? $e : max($prevEnd, $e);
            }
        }

        return ['minutes' => $minutes, 'amount' => round($cents / 100, 2), 'cents' => $cents];
    }

    private function gapCents(int $minutes, float $rate): int
    {
        return $minutes > 0 && $rate > 0 ? (int) round($rate * $minutes / 60 * 100) : 0;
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
        // (même fin, même type) : on choisit un ensemble de moniteurs par classe, pas une permutation.
        $groups = [];
        foreach ($items as $k => $i) {
            $groups[$i['start']][$i['end'].':'.$i['course_type_id']][] = $k;
        }
        ksort($groups);
        $plan = [];
        foreach ($groups as $start => $classes) {
            $cls = [];
            foreach ($classes as $lessonKeys) {
                $first = $items[$lessonKeys[0]];
                $eligible = [];
                foreach ($teacherIds as $ti => $tid) {
                    if (isset($typesByTeacher[$ti][$first['course_type_id']])) {
                        $eligible[] = $ti;
                    }
                }
                $origCount = [];
                foreach ($lessonKeys as $lk) {
                    $oti = $tIndex[$items[$lk]['teacher_id']];
                    $origCount[$oti] = ($origCount[$oti] ?? 0) + 1;
                }
                $cls[] = ['keys' => $lessonKeys, 'end' => $first['end'], 'eligible' => $eligible, 'orig' => $origCount];
            }
            $plan[] = ['start' => $start, 'classes' => $cls];
        }

        $rateByIndex = array_map(fn ($tid) => (float) $rates[$tid], $teacherIds);
        $this->memo = [];
        $this->expansions = 0;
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
            $key = $this->key($g, $state, $changes);
            $choice = $this->memo[$key][1];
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
     * @return array{0:int, 1:?array} [objectif (centimes × 1000 + changements), choix par classe]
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
            function (array $choice, int $cents, int $deltaChanges, array $newLastEnd) use (&$bestValue, &$bestChoice, $g, $changes, $plan, $rates, $maxChanges) {
                if ($changes + $deltaChanges > $maxChanges) {
                    return;
                }
                [$sub] = $this->best($g + 1, $newLastEnd, $changes + $deltaChanges, $plan, $rates, $maxChanges);
                if ($sub >= PHP_INT_MAX) {
                    return;
                }
                $value = $cents * 1000 + $deltaChanges + $sub;
                if ($value < $bestValue) {
                    $bestValue = $value;
                    $bestChoice = $choice;
                }
            });

        return $this->memo[$key] = [$bestValue, $bestChoice];
    }

    private function enumerateClasses(array $classes, int $c, array $used, array $choice, int $start, array $lastEnd, array $rates, callable $emit, int $cents = 0, int $deltaChanges = 0): void
    {
        if ($c === count($classes)) {
            $emit($choice, $cents, $deltaChanges, $lastEnd);

            return;
        }
        $class = $classes[$c];
        $free = array_values(array_filter($class['eligible'], fn ($ti) => ! isset($used[$ti]) && $lastEnd[$ti] <= $start));
        $need = count($class['keys']);
        foreach ($this->combinations($free, $need) as $combo) {
            $addCents = 0;
            $kept = 0;
            $newLastEnd = $lastEnd;
            $newUsed = $used;
            foreach ($combo as $ti) {
                if ($lastEnd[$ti] >= 0 && $lastEnd[$ti] < $start) {
                    $addCents += $this->gapCents(intdiv($start - $lastEnd[$ti], 60), $rates[$ti]);
                }
                $kept += min(1, $class['orig'][$ti] ?? 0);
                $newLastEnd[$ti] = $class['end'];
                $newUsed[$ti] = true;
            }
            $newChoice = $choice;
            $newChoice[$c] = $combo;
            $this->enumerateClasses($classes, $c + 1, $newUsed, $newChoice, $start, $newLastEnd, $rates, $emit,
                $cents + $addCents, $deltaChanges + ($need - $kept));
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
                        'Ce choix ferait donner deux cours en même temps à un moniteur : appliquez le groupe entier ou recalculez.', 409);
                }
            }
        }
    }
}
