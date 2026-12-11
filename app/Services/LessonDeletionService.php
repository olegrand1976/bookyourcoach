<?php

namespace App\Services;

use App\Support\Sql;
use App\Models\Lesson;
use App\Models\SubscriptionInstance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LessonDeletionService
{
    /**
     * Résout l'élève participant cible pour un cours (suppression / cascade).
     */
    public function resolveParticipantStudentId(Lesson $lesson): ?int
    {
        $lesson->loadMissing(['students', 'subscriptionInstances.students']);

        if ($lesson->student_id !== null) {
            return (int) $lesson->student_id;
        }

        $pivotStudents = $lesson->students;
        if ($pivotStudents->count() === 1) {
            return (int) $pivotStudents->first()->id;
        }

        if ($pivotStudents->count() > 1) {
            return null;
        }

        $instances = $lesson->subscriptionInstances;
        if ($instances->count() === 1) {
            $instanceStudents = $instances->first()->students;
            if ($instanceStudents->count() === 1) {
                return (int) $instanceStudents->first()->id;
            }
        }

        return null;
    }

    /**
     * @return array{
     *     target_lesson: array<string, mixed>,
     *     affected_lessons: array<int, array<string, mixed>>,
     *     sibling_warnings: array<int, array<string, mixed>>,
     *     target_student_id: int|null,
     *     requires_student_selection: bool
     * }
     */
    public function previewDeletion(Lesson $lesson, string $cancelScope, string $action = 'delete'): array
    {
        $lesson->loadMissing([
            'student.user',
            'students.user',
            'teacher.user',
            'courseType',
            'subscriptionInstances.students.user',
        ]);

        $targetStudentId = $this->resolveParticipantStudentId($lesson);
        $lessons = $this->resolveLessonsToProcess($lesson, $cancelScope, $action, null, $targetStudentId);

        $affected = $lessons->map(fn (Lesson $l) => $this->serializeLessonSummary($l))->values()->all();

        return [
            'target_lesson' => $this->serializeLessonSummary($lesson),
            'affected_lessons' => $affected,
            'sibling_warnings' => $this->collectSiblingWarnings($lesson, $targetStudentId),
            'target_student_id' => $targetStudentId,
            'requires_student_selection' => $targetStudentId === null && $lesson->subscriptionInstances->isNotEmpty(),
        ];
    }

    /**
     * Cours à traiter pour cancel/delete (sans mutation).
     *
     * @param  array<int>|null  $explicitLessonIds
     * @return Collection<int, Lesson>
     */
    public function resolveLessonsToProcess(
        Lesson $lesson,
        string $cancelScope,
        string $action,
        ?array $explicitLessonIds = null,
        ?int $targetStudentId = null
    ): Collection {
        $targetStudentId = $targetStudentId ?? $this->resolveParticipantStudentId($lesson);

        if ($explicitLessonIds !== null && $explicitLessonIds !== []) {
            return $this->resolveExplicitLessonIdsSubset(
                $lesson,
                $cancelScope,
                $action,
                $explicitLessonIds,
                $targetStudentId
            );
        }

        if ($cancelScope === 'single') {
            return collect([$lesson]);
        }

        if ($targetStudentId === null) {
            return collect([$lesson]);
        }

        $lesson->loadMissing('subscriptionInstances');
        $collection = collect([$lesson]);

        $subscriptionInstance = $lesson->subscriptionInstances->first();

        // Soft-delete détache le pivot : retomber sur cancelled_subscription_instance_ids pour la cascade
        if ($subscriptionInstance === null) {
            $fallbackIds = collect($lesson->cancelled_subscription_instance_ids ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->values()
                ->all();
            if ($fallbackIds !== []) {
                $subscriptionInstance = SubscriptionInstance::query()
                    ->whereIn('id', $fallbackIds)
                    ->whereHas('subscription', fn ($q) => $q->where('club_id', $lesson->club_id))
                    ->first();
            }
        }

        if ($subscriptionInstance === null) {
            return $collection;
        }

        $futureLessons = $this->queryFutureLessonsForSameSlot($lesson, $subscriptionInstance, $targetStudentId, $action);

        return $collection->merge($futureLessons)->unique('id')->values();
    }

    /**
     * Restreint lesson_ids au périmètre autorisé (preview / cascade sans liste explicite).
     *
     * @param  array<int>  $explicitLessonIds
     * @return Collection<int, Lesson>
     */
    public function resolveExplicitLessonIdsSubset(
        Lesson $lesson,
        string $cancelScope,
        string $action,
        array $explicitLessonIds,
        ?int $targetStudentId = null
    ): Collection {
        $requested = array_values(array_unique(array_map('intval', $explicitLessonIds)));
        $allowed = $this->resolveLessonsToProcess($lesson, $cancelScope, $action, null, $targetStudentId);
        $allowedIds = $allowed->pluck('id')->map(fn ($id) => (int) $id)->all();

        $illegal = array_values(array_diff($requested, $allowedIds));
        if ($illegal !== []) {
            throw new \InvalidArgumentException(
                'Un ou plusieurs cours sont hors du périmètre autorisé pour cette action.',
                422
            );
        }

        return $allowed
            ->whereIn('id', $requested)
            ->sortBy('start_time')
            ->values();
    }

    /**
     * Filtre les cours futurs d'une instance pour le même créneau et le même élève.
     * Pour delete/cancel : restreint aussi au même enseignant (couple élève/moniteur).
     * Pour update : pas de filtre enseignant (exceptions moniteur + propagation horaire).
     *
     * @return Collection<int, Lesson>
     */
    public function queryFutureLessonsForSameSlot(
        Lesson $referenceLesson,
        SubscriptionInstance $subscriptionInstance,
        int $targetStudentId,
        string $action = 'delete',
        ?Carbon $slotReferenceStart = null,
        ?Carbon $slotReferenceEnd = null,
        ?Carbon $afterDateTime = null,
    ): Collection {
        $lessonStartDateTime = $slotReferenceStart ?? Carbon::parse($referenceLesson->start_time);
        $lessonEndDateTime = $slotReferenceEnd ?? Carbon::parse($referenceLesson->end_time ?? $referenceLesson->start_time);
        $pivotDateTime = $afterDateTime ?? $lessonStartDateTime;
        $lessonDayOfWeekCarbon = $lessonStartDateTime->dayOfWeek;
        $lessonDayOfWeekMySQL = $lessonDayOfWeekCarbon === 0 ? 1 : ($lessonDayOfWeekCarbon + 1);
        $lessonStartTime = $lessonStartDateTime->format('H:i:s');
        $lessonEndTime = $lessonEndDateTime->format('H:i:s');

        // Mise à jour « tous les cours futurs » : la série a pu basculer sur le carnet suivant de
        // l'élève, ses cours futurs portent alors cet autre abonnement. Suppression et annulation
        // gardent leur périmètre (cet abonnement seul).
        $query = $action === 'update'
            ? Lesson::query()->whereHas(
                'subscriptionInstances',
                fn ($q) => $q->whereIn(
                    'subscription_instances.id',
                    $subscriptionInstance->idsWithSameStudentInClub($targetStudentId)
                )
            )
            : $subscriptionInstance->lessons();

        $query = $query
            ->where('lessons.start_time', '>', $pivotDateTime)
            ->where('lessons.id', '!=', $referenceLesson->id)
            ->whereRaw(Sql::jourSemaine('lessons.start_time').' = ?', [$lessonDayOfWeekMySQL])
            ->whereRaw(Sql::heure('lessons.start_time').' = ?', [$lessonStartTime])
            ->whereRaw(Sql::heure('lessons.end_time').' = ?', [$lessonEndTime])
            ->where('lessons.club_id', $referenceLesson->club_id);

        // Suppression / annulation : couple élève + enseignant uniquement
        if (in_array($action, ['delete', 'cancel'], true)) {
            $referenceTeacherId = $referenceLesson->teacher_id !== null
                ? (int) $referenceLesson->teacher_id
                : null;
            if ($referenceTeacherId !== null) {
                $query->where('lessons.teacher_id', $referenceTeacherId);
            } else {
                $query->whereNull('lessons.teacher_id');
            }
        }

        // Delete : inclure soft-deleted pour purge définitive (cartes « Supprimé »)
        if ($action === 'delete') {
            $query->withTrashed();
        }

        $this->applyParticipantStudentFilter($query, $targetStudentId);

        if ($action === 'cancel') {
            if ($referenceLesson->status === 'cancelled') {
                $query->where('lessons.status', '=', 'cancelled');
            } else {
                $query->where('lessons.status', '!=', 'cancelled');
            }
        } elseif ($action === 'update') {
            $query->where('lessons.status', '!=', 'cancelled');
        }

        return $query->with(['student.user', 'students.user', 'courseType'])->get();
    }

    /**
     * Applique le filtre élève (colonne ou pivot lesson_student).
     *
     * @param  Builder<Lesson>|Relation<Lesson, mixed>  $query
     */
    public function applyParticipantStudentFilter(Builder|Relation $query, int $targetStudentId): void
    {
        $query->where(function ($q) use ($targetStudentId) {
            $q->where('lessons.student_id', $targetStudentId)
                ->orWhereHas('students', function (Builder $sq) use ($targetStudentId) {
                    $sq->where('students.id', $targetStudentId);
                });
        });
    }

    /**
     * Autres cours même instance + même date calendaire, autre élève.
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectSiblingWarnings(Lesson $lesson, ?int $targetStudentId): array
    {
        $lesson->loadMissing(['subscriptionInstances.students.user', 'student.user', 'students.user']);

        if ($lesson->subscriptionInstances->isEmpty()) {
            return [];
        }

        $instance = $lesson->subscriptionInstances->first();
        $calendarDate = Carbon::parse($lesson->start_time)->toDateString();

        $siblings = $instance->lessons()
            ->where('lessons.id', '!=', $lesson->id)
            ->whereDate('lessons.start_time', $calendarDate)
            ->with(['student.user', 'students.user', 'courseType'])
            ->get()
            ->filter(function (Lesson $other) use ($targetStudentId) {
                if ($targetStudentId === null) {
                    return true;
                }

                $otherStudentId = $this->resolveParticipantStudentId($other);

                return $otherStudentId === null || $otherStudentId !== $targetStudentId;
            });

        return $siblings->map(fn (Lesson $l) => $this->serializeLessonSummary($l))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeLessonSummary(Lesson $lesson): array
    {
        $lesson->loadMissing(['student.user', 'students.user', 'teacher.user', 'courseType']);

        $studentName = null;
        $studentId = $lesson->student_id;

        if ($lesson->student) {
            $studentName = $lesson->student->user?->name
                ?? trim(($lesson->student->first_name ?? '') . ' ' . ($lesson->student->last_name ?? ''));
        } elseif ($lesson->students->isNotEmpty()) {
            $studentName = $lesson->students->map(function ($s) {
                return $s->user?->name ?? trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
            })->filter()->join(', ');
            $studentId = $studentId ?? $lesson->students->first()?->id;
        }

        return [
            'id' => $lesson->id,
            'start_time' => $lesson->start_time?->toIso8601String(),
            'end_time' => $lesson->end_time?->toIso8601String(),
            'status' => $lesson->status,
            'student_id' => $studentId,
            'student_name' => $studentName ?: 'Élève non défini',
            'teacher_name' => $lesson->teacher?->user?->name ?? 'Non assigné',
            'course_type_name' => $lesson->courseType?->name ?? 'Cours',
        ];
    }
}
