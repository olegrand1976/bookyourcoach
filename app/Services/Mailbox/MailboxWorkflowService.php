<?php

namespace App\Services\Mailbox;

use App\Models\Club;
use App\Models\ClubMailboxMessage;
use App\Models\Lesson;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Métier d'un e-mail de la boîte commune (lot 2), propre à activibe : statut, attribution
 * à un responsable, note interne, rattachement à un élève et/ou à un cours du club.
 * Tout est cloisonné par club : un responsable, un élève ou un cours d'un autre club est
 * refusé comme s'il n'existait pas.
 */
class MailboxWorkflowService
{
    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly MailboxNotifier $notifier,
    ) {}

    /**
     * Applique les champs présents dans $changes (les absents ne bougent pas).
     *
     * @param  array{status?: string, assigned_user_id?: ?int, note?: ?string, student_id?: ?int, lesson_id?: ?int}  $changes
     *
     * @throws MailboxWorkflowException
     */
    public function update(Club $club, ClubMailboxMessage $message, User $user, array $changes): ClubMailboxMessage
    {
        $now = now();
        $newAssignee = null;

        if (array_key_exists('status', $changes) && $changes['status'] !== $message->status) {
            $message->forceFill([
                'status' => $changes['status'],
                'status_changed_at' => $now,
                'status_changed_by_user_id' => $user->id,
            ]);
        }

        if (array_key_exists('assigned_user_id', $changes)) {
            $assigneeId = $changes['assigned_user_id'] !== null ? (int) $changes['assigned_user_id'] : null;
            if ($assigneeId !== null) {
                $newAssignee = $this->assignees($club)->firstWhere('id', $assigneeId);
                if (! $newAssignee) {
                    throw new MailboxWorkflowException('assigned_user_id', 'Ce responsable n\'appartient pas au club.');
                }
            }
            if ($assigneeId !== $message->assigned_user_id) {
                $message->forceFill(['assigned_user_id' => $assigneeId, 'assigned_at' => $assigneeId ? $now : null]);
            } else {
                $newAssignee = null;
            }
        }

        if (array_key_exists('note', $changes)) {
            $note = $changes['note'] !== null ? trim((string) $changes['note']) : null;
            $note = $note === '' ? null : $note;
            if ($note !== $message->note) {
                $message->forceFill([
                    'note' => $note,
                    'note_updated_at' => $now,
                    'note_updated_by_user_id' => $user->id,
                ]);
            }
        }

        if (array_key_exists('student_id', $changes)) {
            $studentId = $changes['student_id'] !== null ? (int) $changes['student_id'] : null;
            if ($studentId !== null && ! $this->studentsOfClub($club)->whereKey($studentId)->exists()) {
                throw new MailboxWorkflowException('student_id', 'Élève introuvable dans ce club.');
            }
            $message->student_id = $studentId;
        }

        if (array_key_exists('lesson_id', $changes)) {
            $lessonId = $changes['lesson_id'] !== null ? (int) $changes['lesson_id'] : null;
            if ($lessonId !== null && ! Lesson::query()->where('club_id', $club->id)->whereKey($lessonId)->exists()) {
                throw new MailboxWorkflowException('lesson_id', 'Cours introuvable dans ce club.');
            }
            $message->lesson_id = $lessonId;
        }

        $message->save();

        if ($newAssignee instanceof User) {
            $this->notifier->assigned($message, $newAssignee, $user);
        }

        return $message;
    }

    /**
     * Responsables du club à qui attribuer un e-mail (ceux qui voient la boîte).
     *
     * @return Collection<int, User>
     */
    public function assignees(Club $club): Collection
    {
        return $club->stakeholderUsers()
            ->filter(fn (User $u) => $this->access->adminClub($u)?->id === $club->id)
            ->sortBy(fn (User $u) => mb_strtolower((string) $u->name))
            ->values();
    }

    /**
     * Élèves du club dont le nom ou l'adresse contient $term.
     *
     * @return Collection<int, Student>
     */
    public function searchStudents(Club $club, string $term, int $limit = 20): Collection
    {
        $like = '%'.addcslashes(trim($term), '\\%_').'%';

        return $this->studentsOfClub($club)
            ->with('user:id,name,email')
            ->where(function (Builder $q) use ($like) {
                $q->whereLike('first_name', $like)
                    ->orWhereLike('last_name', $like)
                    ->orWhereHas('user', fn (Builder $u) => $u->whereLike('name', $like)->orWhereLike('email', $like));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit($limit)
            ->get();
    }

    /**
     * Élèves du club dont le compte (ou le foyer) a l'adresse de l'expéditeur : proposés au
     * rattachement, jamais rattachés d'office.
     *
     * @param  list<string>  $emails
     * @return Collection<int, Student>
     */
    public function suggestStudents(Club $club, array $emails): Collection
    {
        $emails = array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), $emails))));
        if ($emails === []) {
            return collect();
        }

        $userIds = User::query()->whereIn(DB::raw('lower(email)'), $emails)->pluck('id');
        if ($userIds->isEmpty()) {
            return collect();
        }
        // Foyer : comptes fusionnés (users.household_root_id) autour du même titulaire.
        $roots = User::query()->whereIn('id', $userIds)->get(['id', 'household_root_id'])
            ->map(fn (User $u) => (int) ($u->household_root_id ?: $u->id));
        $household = User::query()
            ->whereIn('id', $roots)->orWhereIn('household_root_id', $roots)
            ->pluck('id')->merge($userIds)->unique()->values();

        return $this->studentsOfClub($club)
            ->with('user:id,name,email')
            ->whereIn('user_id', $household)
            ->orderBy('first_name')
            ->limit(10)
            ->get();
    }

    /**
     * Cours du club, d'un élève donné (ou de tous) autour d'une date.
     *
     * @return Collection<int, Lesson>
     */
    public function searchLessons(Club $club, ?int $studentId, ?string $date, int $limit = 30): Collection
    {
        $center = $date ? \Illuminate\Support\Carbon::parse($date) : now();
        $query = Lesson::query()
            ->where('club_id', $club->id)
            ->with(['teacher.user:id,name', 'student:id,first_name,last_name,user_id', 'courseType:id,name'])
            ->orderBy('start_time');

        if ($studentId !== null) {
            $query->where(function (Builder $q) use ($studentId) {
                $q->where('student_id', $studentId)
                    ->orWhereHas('students', fn (Builder $s) => $s->where('students.id', $studentId));
            });
            $query->whereBetween('start_time', [$center->copy()->subDays(60)->startOfDay(), $center->copy()->addDays(60)->endOfDay()]);
        } else {
            $query->whereBetween('start_time', [$center->copy()->startOfDay(), $center->copy()->endOfDay()]);
        }

        return $query->limit($limit)->get();
    }

    private function studentsOfClub(Club $club): Builder
    {
        return Student::query()->where(function (Builder $q) use ($club) {
            $q->where('students.club_id', $club->id)
                ->orWhereHas('clubs', fn (Builder $c) => $c->where('clubs.id', $club->id));
        });
    }
}
