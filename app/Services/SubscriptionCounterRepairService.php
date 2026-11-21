<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Lesson;
use App\Models\LessonActionLog;
use App\Models\Subscription;
use App\Models\SubscriptionInstance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vérification des compteurs d'abonnements d'un club : simulation sans écriture,
 * puis application aux seuls carnets validés par le club.
 */
class SubscriptionCounterRepairService
{
    public function __construct(
        private readonly ClubClosureDayService $closureDayService,
        private readonly LessonActionLogService $actionLogService,
    ) {}

    /**
     * Carnets du club dont le compteur changerait, ou qui ont des cours futurs en excédent,
     * ou dont les cours passés dépassent déjà le plafond (alerte, aucune correction automatique).
     *
     * @return array{items: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function preview(Club $club): array
    {
        $items = [];
        $instances = $this->instancesForClub($club);

        foreach ($instances as $instance) {
            $item = $this->describe($instance);
            if ($item['changes_counter'] || $item['future_excess_lessons'] !== [] || $item['past_overflow']) {
                $items[] = $item;
            }
        }

        return [
            'items' => $items,
            'summary' => [
                'checked' => $instances->count(),
                'counter_changes' => count(array_filter($items, fn ($i) => $i['changes_counter'])),
                'with_future_excess' => count(array_filter($items, fn ($i) => $i['future_excess_lessons'] !== [])),
                'past_overflow' => count(array_filter($items, fn ($i) => $i['past_overflow'])),
            ],
        ];
    }

    /**
     * Recalcule les carnets choisis ; les cours futurs en excédent ne sont détachés
     * que pour les carnets explicitement listés dans $detachExcessFor.
     *
     * @param  list<int>  $instanceIds
     * @param  list<int>  $detachExcessFor
     * @return list<array{instance_id: int, subscription_number: ?string, old_lessons_used: int, new_lessons_used: int, detached_lesson_ids: list<int>}>
     */
    public function apply(Club $club, array $instanceIds, array $detachExcessFor, ?User $actor = null): array
    {
        $detachSet = array_fill_keys(array_map('intval', $detachExcessFor), true);
        $results = [];

        DB::transaction(function () use ($club, $instanceIds, $detachSet, $actor, &$results) {
            $instances = $this->instancesForClub($club)->whereIn('id', array_map('intval', $instanceIds));

            foreach ($instances as $instance) {
                $oldLessonsUsed = (int) $instance->lessons_used;
                $detached = [];

                if (isset($detachSet[$instance->id])) {
                    $detached = $this->futureExcessLessons($instance)->pluck('id')->all();
                    if ($detached !== []) {
                        $instance->lessons()->detach($detached);
                        foreach ($detached as $lessonId) {
                            $this->logUnlinked((int) $club->id, $actor, (int) $lessonId, (int) $instance->id);
                        }
                    }
                }

                $instance->refresh();
                $instance->recalculateLessonsUsed();
                $instance->checkAndUpdateStatus();

                $results[] = [
                    'instance_id' => (int) $instance->id,
                    'subscription_number' => $instance->subscription?->subscription_number,
                    'old_lessons_used' => $oldLessonsUsed,
                    'new_lessons_used' => (int) $instance->lessons_used,
                    'detached_lesson_ids' => array_map('intval', $detached),
                ];
            }
        });

        Log::info('Compteurs d\'abonnements corrigés', [
            'club_id' => $club->id,
            'performed_by_user_id' => $actor?->id,
            'results' => $results,
        ]);

        return $results;
    }

    /**
     * Cours futurs rattachés au-delà de la capacité restante, les plus lointains d'abord.
     * Capacité inconnue (carnet legacy sans modèle) : rien n'est considéré en excédent.
     *
     * @return Collection<int, object{id: int, start_time: string}>
     */
    public function futureExcessLessons(SubscriptionInstance $instance): Collection
    {
        return $this->excessLessons($instance, false);
    }

    /**
     * Reporte les cours rattachés au-delà de la capacité sur l'abonnement valide suivant de l'élève
     * (laissés sans abonnement s'il n'y en a aucun), puis recalcule le carnet.
     * Par défaut seuls les cours à venir ; $includePast remet en ordre un carnet déjà dépassé
     * (cours postérieurs à la correction manuelle, les plus récents d'abord).
     *
     * @return list<array{lesson_id: int, start_time: string, from: int, to: ?int}>
     */
    public function relinkExcessLessons(
        SubscriptionInstance $instance,
        ?User $actor = null,
        bool $includePast = false,
        string $reason = 'counter_correction_excess',
    ): array {
        $moved = [];

        DB::transaction(function () use ($instance, $actor, $includePast, $reason, &$moved) {
            $studentIds = $instance->students()->pluck('students.id')->map(fn ($id) => (int) $id)->all();

            foreach ($this->excessLessons($instance, $includePast) as $row) {
                $lesson = Lesson::find($row->id);
                if (! $lesson) {
                    continue;
                }

                $instance->lessons()->detach($lesson->id);
                $this->logAction((int) $lesson->club_id, $actor, LessonActionLog::ACTION_SUBSCRIPTION_UNLINKED,
                    (int) $lesson->id, (int) $instance->id, $reason);

                $target = $this->nextInstanceFor($lesson, $instance, $studentIds);
                if ($target !== null) {
                    $this->logAction((int) $lesson->club_id, $actor, LessonActionLog::ACTION_SUBSCRIPTION_LINKED,
                        (int) $lesson->id, (int) $target->id, $reason);
                }

                $moved[] = [
                    'lesson_id' => (int) $lesson->id,
                    'start_time' => (string) $row->start_time,
                    'from' => (int) $instance->id,
                    'to' => $target?->id !== null ? (int) $target->id : null,
                ];
            }

            if ($moved !== []) {
                $instance->refresh();
                $instance->recalculateLessonsUsed();
                $instance->checkAndUpdateStatus();
            }
        });

        if ($moved !== []) {
            Log::info('Cours en excédent reportés sur l\'abonnement suivant', [
                'subscription_instance_id' => $instance->id,
                'performed_by_user_id' => $actor?->id,
                'moved' => $moved,
            ]);
        }

        return $moved;
    }

    /**
     * Abonnement valide à la date du cours pour un élève du carnet participant au cours, hors carnet d'origine.
     *
     * @param  list<int>  $studentIds
     */
    private function nextInstanceFor(Lesson $lesson, SubscriptionInstance $from, array $studentIds): ?SubscriptionInstance
    {
        $participants = array_map('intval', array_merge(
            $lesson->student_id ? [(int) $lesson->student_id] : [],
            $lesson->students()->pluck('students.id')->all()
        ));
        $candidates = $studentIds === [] ? $participants : array_values(array_intersect($participants, $studentIds));

        foreach (array_unique($candidates) as $studentId) {
            $target = SubscriptionInstance::findActiveSubscriptionForLesson(
                (int) $studentId,
                (int) $lesson->course_type_id,
                (int) $lesson->club_id,
                Carbon::parse($lesson->start_time),
                excludeInstanceIds: [(int) $from->id],
            );
            if ($target === null) {
                continue;
            }
            try {
                $target->consumeLesson($lesson);
            } catch (\Throwable $e) {
                Log::info('Report d\'un cours en excédent impossible sur ce carnet', [
                    'lesson_id' => $lesson->id,
                    'subscription_instance_id' => $target->id,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }
            if ($target->lessons()->where('lesson_id', $lesson->id)->exists()) {
                return $target;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, object{id: int, start_time: string}>
     */
    private function excessLessons(SubscriptionInstance $instance, bool $includePast): Collection
    {
        $instance->loadMissing('subscription.template');
        $capacity = (int) ($instance->subscription?->total_available_lessons ?? 0);
        if ($capacity <= 0) {
            return collect();
        }

        $maxAttached = max(0, $capacity - max(0, (int) ($instance->manual_lessons_used ?? 0)));
        $excess = $instance->getAttachedCountableLessonsCount() - $maxAttached;
        if ($excess <= 0) {
            return collect();
        }

        $query = DB::table('subscription_lessons')
            ->join('lessons', 'subscription_lessons.lesson_id', '=', 'lessons.id')
            ->where('subscription_lessons.subscription_instance_id', $instance->id)
            ->whereNull('lessons.deleted_at')
            ->whereIn('lessons.status', ['pending', 'confirmed', 'completed'])
            ->when(! $includePast, fn ($q) => $q->where('lessons.start_time', '>', Carbon::now()))
            // Avant la correction manuelle, les cours sont déjà inclus dans la base : ils ne sont pas en excédent.
            ->when($instance->lessons_used_reset_at, fn ($q, $resetAt) => $q->where('lessons.start_time', '>', $resetAt));
        // Un cours de jour de congé n'est pas décompté : le détacher ne résorberait pas l'excédent.
        $this->closureDayService->excludeClosedDaysFromQuery($query);

        return $query
            ->orderByDesc('lessons.start_time')
            ->limit($excess)
            ->get(['lessons.id', 'lessons.start_time'])
            ->map(fn ($row) => (object) ['id' => (int) $row->id, 'start_time' => (string) $row->start_time]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(SubscriptionInstance $instance): array
    {
        $current = (int) $instance->lessons_used;
        $manual = max(0, (int) ($instance->manual_lessons_used ?? 0));
        $recalculated = $manual + $instance->getConsumedLessonsCount();
        $overflow = $instance->getPastOverflowInfo();

        return [
            'instance_id' => (int) $instance->id,
            'subscription_number' => $instance->subscription?->subscription_number,
            'status' => $instance->status,
            'students' => $instance->students
                ->map(fn ($s) => $s->name)
                ->filter()
                ->values()
                ->all(),
            'capacity' => (int) $overflow['capacity'],
            'manual_lessons_used' => $manual,
            'current_lessons_used' => $current,
            'recalculated_lessons_used' => $recalculated,
            'changes_counter' => $current !== $recalculated,
            'closure_day_lessons' => $this->closureDayLessons($instance),
            'future_excess_lessons' => $this->futureExcessLessons($instance)
                ->map(fn ($l) => ['id' => $l->id, 'start_time' => $l->start_time])
                ->values()
                ->all(),
            // Alerte réservée aux carnets actifs : l'historique des carnets clos ne se corrige plus.
            'past_overflow' => $instance->status === 'active' && $overflow['past_exceeds_capacity'],
        ];
    }

    /**
     * Cours rattachés tombant un jour de congé club : ils ne sont plus décomptés.
     *
     * @return list<array{id: int, start_time: string}>
     */
    private function closureDayLessons(SubscriptionInstance $instance): array
    {
        $query = DB::table('subscription_lessons')
            ->join('lessons', 'subscription_lessons.lesson_id', '=', 'lessons.id')
            ->where('subscription_lessons.subscription_instance_id', $instance->id)
            ->whereNull('lessons.deleted_at')
            ->whereIn('lessons.status', ['pending', 'confirmed', 'completed'])
            ->when($instance->lessons_used_reset_at, fn ($q, $resetAt) => $q->where('lessons.start_time', '>', $resetAt));
        $this->closureDayService->includeOnlyClosedDaysFromQuery($query);

        return $query->orderBy('lessons.start_time')
            ->get(['lessons.id', 'lessons.start_time'])
            ->map(fn ($row) => ['id' => (int) $row->id, 'start_time' => (string) $row->start_time])
            ->all();
    }

    private function logAction(int $clubId, ?User $actor, string $action, int $lessonId, int $instanceId, string $reason): void
    {
        try {
            $this->actionLogService->logForClub($clubId, $action, $actor, $actor?->role ?? 'system',
                $lessonId, null, $instanceId, ['reason' => $reason]);
        } catch (\Throwable $e) {
            // Le journal d'audit ne doit jamais faire échouer (ni annuler) le report.
            Log::warning('Report des cours en excédent : journalisation impossible', [
                'lesson_id' => $lessonId,
                'subscription_instance_id' => $instanceId,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    private function logUnlinked(int $clubId, ?User $actor, int $lessonId, int $instanceId): void
    {
        try {
            $this->actionLogService->logForClub(
                $clubId,
                LessonActionLog::ACTION_SUBSCRIPTION_UNLINKED,
                $actor,
                $actor?->role,
                $lessonId,
                null,
                $instanceId,
                ['reason' => 'counter_repair_future_excess'],
            );
        } catch (\Throwable $e) {
            // Le journal d'audit ne doit jamais faire échouer (ni annuler) la correction.
            Log::warning('Correction des compteurs : journalisation du détachement impossible', [
                'lesson_id' => $lessonId,
                'subscription_instance_id' => $instanceId,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return Collection<int, SubscriptionInstance>
     */
    private function instancesForClub(Club $club): Collection
    {
        return SubscriptionInstance::query()
            ->whereIn('subscription_id', Subscription::forClub($club->id)->select('id'))
            ->with(['subscription.template', 'students.user'])
            ->orderBy('id')
            ->get();
    }
}
