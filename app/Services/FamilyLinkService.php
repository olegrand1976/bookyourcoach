<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gestion des liens "compte famille" : génération de codes d'invitation
 * pour les élèves créés sans email, rattachement à un compte parent,
 * dissociation.
 */
class FamilyLinkService
{
    /**
     * Durée de validité par défaut d'un code d'invitation.
     */
    public const DEFAULT_TTL_DAYS = 30;

    /**
     * Type des liens famille créés par une fusion de comptes : seuls ceux-là sont
     * retirés quand on sépare les comptes (les liens posés à la main restent).
     */
    public const MERGE_RELATIONSHIP = 'account_merge';

    /**
     * Longueur du code généré.
     */
    public const CODE_LENGTH = 10;

    /**
     * Caractères autorisés : Base32 sans 0/O/I/1 (lisibilité humaine).
     */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Nombre maximum de tentatives pour générer un code unique.
     */
    private const MAX_GENERATION_ATTEMPTS = 10;

    /**
     * Génère un code d'invitation pour un élève qui n'a pas encore de compte.
     * Ne fait rien (renvoie le code existant s'il est encore valide).
     *
     * @throws RuntimeException si l'élève a déjà un user_id (déjà rattaché).
     */
    public function generateInviteCode(Student $student): string
    {
        if ($student->user_id !== null) {
            throw new RuntimeException('Impossible de générer un code : cet élève est déjà rattaché à un compte.');
        }

        if ($this->isExistingCodeStillValid($student)) {
            return (string) $student->invite_code;
        }

        return $this->assignFreshCode($student);
    }

    /**
     * Régénère un code (invalide l'ancien). Réservé aux clubs/admins.
     *
     * @throws RuntimeException si l'élève est déjà rattaché.
     */
    public function regenerateInviteCode(Student $student, User $by): string
    {
        if ($student->user_id !== null) {
            throw new RuntimeException('Impossible de régénérer un code : cet élève est déjà rattaché.');
        }

        $code = $this->assignFreshCode($student);

        Log::info('Code d\'invitation famille régénéré', [
            'student_id' => $student->id,
            'by_user_id' => $by->id,
        ]);

        return $code;
    }

    /**
     * Rattache un enfant (Student sans user_id) à un compte parent via le code.
     *
     * @throws RuntimeException avec message court (clé d'erreur) pour mapping HTTP.
     */
    public function linkChildToParent(string $code, User $parent): Student
    {
        $normalized = $this->normalizeCode($code);

        if ($parent->role !== User::ROLE_STUDENT) {
            throw new RuntimeException('parent_role_invalid');
        }

        return DB::transaction(function () use ($normalized, $parent) {
            $student = Student::where('invite_code', $normalized)->lockForUpdate()->first();

            if (! $student) {
                throw new RuntimeException('code_not_found');
            }

            if ($student->user_id !== null) {
                throw new RuntimeException('already_linked');
            }

            if ($student->invite_code_expires_at && $student->invite_code_expires_at->isPast()) {
                throw new RuntimeException('code_expired');
            }

            $student->update([
                'user_id' => $parent->id,
                'invite_code' => null,
                'invite_code_expires_at' => null,
                'linked_by_user_id' => $parent->id,
                'linked_at' => now(),
            ]);

            $this->maybeAttachFamilyLink($student, $parent);

            Log::info('Enfant rattaché au compte parent', [
                'student_id' => $student->id,
                'parent_user_id' => $parent->id,
            ]);

            return $student->fresh();
        });
    }

    /**
     * Dissocie un enfant du compte parent et regénère un code.
     */
    public function unlinkChildFromParent(Student $child, User $by): Student
    {
        if ($child->user_id === null) {
            throw new RuntimeException('not_linked');
        }

        return DB::transaction(function () use ($child, $by) {
            $previousParentId = $child->user_id;

            $child->update([
                'user_id' => null,
                'linked_at' => null,
                'linked_by_user_id' => null,
            ]);

            $newCode = $this->assignFreshCode($child);

            $this->detachFamilyLinks($child->id, $previousParentId);
            $this->detachMergeLinksFromGroup($child->id, (int) $previousParentId);

            Log::info('Enfant dissocié du compte parent', [
                'student_id' => $child->id,
                'previous_parent_user_id' => $previousParentId,
                'by_user_id' => $by->id,
                'new_code_generated' => true,
            ]);

            $child->setAttribute('invite_code', $newCode);

            return $child;
        });
    }

    /**
     * Rattache un élève au compte élève existant qui porte l'email saisi par le club :
     * même user_id = même foyer (le titulaire du compte voit les deux élèves). Le lien
     * student_family_links rend le rattachement visible dans la fiche côté club.
     * Les liens avec les élèves de l'ancien compte éventuel sont retirés.
     */
    public function attachToAccount(Student $student, User $account, User $by): void
    {
        if ($account->primaryRole() !== User::ROLE_STUDENT) {
            throw new RuntimeException('account_role_invalid');
        }

        $previousUserId = $student->user_id;

        $student->update([
            'user_id' => $account->id,
            'invite_code' => null,
            'invite_code_expires_at' => null,
            'linked_by_user_id' => $by->id,
            'linked_at' => now(),
        ]);

        if ($previousUserId && (int) $previousUserId !== (int) $account->id) {
            $this->detachFamilyLinks($student->id, (int) $previousUserId);
            $this->detachMergeLinksFromGroup($student->id, (int) $previousUserId);
        }

        $holder = Student::where('user_id', $account->id)
            ->where('id', '!=', $student->id)
            ->orderBy('id')
            ->first();

        if ($holder) {
            $this->insertFamilyLinkIfMissing($holder, $student, null, $by);
        }

        Log::info('Élève rattaché à un compte existant (même email)', [
            'student_id' => $student->id,
            'account_user_id' => $account->id,
            'previous_user_id' => $previousUserId,
            'by_user_id' => $by->id,
        ]);
    }

    /**
     * Fusionne le compte d'un élève avec un autre compte élève : les deux comptes
     * restent (email et mot de passe propres) mais partagent un seul foyer. Les
     * groupes déjà fusionnés de part et d'autre se rejoignent. L'élève reste sur son
     * compte ; le lien famille avec le titulaire de l'autre compte le rend visible
     * dans la fiche côté club.
     */
    public function mergeAccounts(Student $student, User $target, User $by): void
    {
        $source = $student->user;

        if (! $source || $source->primaryRole() !== User::ROLE_STUDENT || $target->primaryRole() !== User::ROLE_STUDENT) {
            throw new RuntimeException('account_role_invalid');
        }

        $sourceRoot = (int) ($source->household_root_id ?? $source->id);
        $targetRoot = (int) ($target->household_root_id ?? $target->id);

        if ($sourceRoot !== $targetRoot) {
            // Tout le groupe source passe sous la référence du groupe cible.
            User::query()
                ->where('id', $sourceRoot)
                ->orWhere('household_root_id', $sourceRoot)
                ->update(['household_root_id' => $targetRoot]);
        }

        $holder = Student::where('user_id', $target->id)->orderBy('id')->first();
        if ($holder && $holder->id !== $student->id) {
            $this->insertFamilyLinkIfMissing($holder, $student, self::MERGE_RELATIONSHIP, $by);
        }

        Log::info('Comptes élèves fusionnés (même foyer)', [
            'student_id' => $student->id,
            'source_user_id' => $source->id,
            'target_user_id' => $target->id,
            'household_root_id' => $targetRoot,
            'by_user_id' => $by->id,
        ]);
    }

    /**
     * Défait la fusion pour ce compte : il quitte le groupe et retrouve un foyer à lui
     * seul. Si c'était le compte de référence, le plus ancien des autres comptes le
     * devient. Les liens famille créés par la fusion sont retirés ; ceux posés à la main
     * (fratrie liée par le club, etc.) restent.
     *
     * @throws RuntimeException('not_merged') si le compte n'est fusionné avec aucun autre.
     */
    public function separateAccount(User $account, User $by): void
    {
        $groupIds = $account->householdAccountIds();
        $remainingIds = array_values(array_diff($groupIds, [(int) $account->id]));

        if ($remainingIds === []) {
            throw new RuntimeException('not_merged');
        }

        DB::transaction(function () use ($account, $remainingIds, $by) {
            if ($account->household_root_id === null) {
                $account->promoteNextHouseholdRoot();
            } else {
                User::query()->where('id', $account->id)->update(['household_root_id' => null]);
            }

            $ownStudentIds = Student::where('user_id', $account->id)->pluck('id')->all();
            $otherStudentIds = Student::whereIn('user_id', $remainingIds)->pluck('id')->all();

            if ($ownStudentIds !== [] && $otherStudentIds !== []) {
                DB::table('student_family_links')
                    ->where('relationship_type', self::MERGE_RELATIONSHIP)
                    ->where(function ($q) use ($ownStudentIds, $otherStudentIds) {
                        $q->where(function ($q) use ($ownStudentIds, $otherStudentIds) {
                            $q->whereIn('primary_student_id', $ownStudentIds)
                                ->whereIn('linked_student_id', $otherStudentIds);
                        })->orWhere(function ($q) use ($ownStudentIds, $otherStudentIds) {
                            $q->whereIn('primary_student_id', $otherStudentIds)
                                ->whereIn('linked_student_id', $ownStudentIds);
                        });
                    })
                    ->delete();
            }

            Log::info('Compte élève séparé du foyer fusionné', [
                'account_user_id' => $account->id,
                'remaining_user_ids' => $remainingIds,
                'by_user_id' => $by->id,
            ]);
        });

        $account->refresh();
    }

    /**
     * Sort un élève d'un compte partagé avant de lui en donner un propre : retire
     * les liens famille avec les autres élèves de ce compte.
     */
    public function detachFromSharedAccount(Student $student): void
    {
        if ($student->user_id === null) {
            return;
        }

        $this->detachFamilyLinks($student->id, (int) $student->user_id);
        $this->detachMergeLinksFromGroup($student->id, (int) $student->user_id);
    }

    /**
     * E-mail au compte élève qui voit désormais un autre élève (rattachement, fusion, lien par le club).
     * Rien si le compte n'est pas un compte élève, n'a pas d'email valide ou si son titulaire a coupé
     * les notifications. Un échec d'envoi ne remet jamais l'association en cause.
     */
    public function notifyNewlyVisible(?User $account, Student $student, string $clubName): bool
    {
        if (! $account || $account->primaryRole() !== User::ROLE_STUDENT
            || ! filter_var(trim((string) $account->email), FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $holder = Student::where('user_id', $account->id)->orderBy('id')->first();
        if ($holder && $holder->notifications_enabled === false) {
            return false;
        }

        $name = trim(($student->first_name ?? '').' '.($student->last_name ?? '')) ?: ($student->name ?? 'Élève');

        try {
            $account->notify(new \App\Notifications\StudentHouseholdLinkedNotification($clubName, $name));
        } catch (\Throwable $e) {
            Log::error('Association d\'élèves : e-mail au compte impossible', [
                'account_user_id' => $account->id,
                'student_id' => $student->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Normalise un code saisi (uppercase, suppression espaces/tirets).
     */
    public function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
    }

    private function isExistingCodeStillValid(Student $student): bool
    {
        if (empty($student->invite_code)) {
            return false;
        }

        if (! $student->invite_code_expires_at) {
            return true;
        }

        return $student->invite_code_expires_at->isFuture();
    }

    private function assignFreshCode(Student $student): string
    {
        $code = $this->generateUniqueCode();

        $student->update([
            'invite_code' => $code,
            'invite_code_expires_at' => now()->addDays(self::DEFAULT_TTL_DAYS),
        ]);

        return $code;
    }

    private function generateUniqueCode(): string
    {
        for ($i = 0; $i < self::MAX_GENERATION_ATTEMPTS; $i++) {
            $candidate = $this->randomCode();

            if (! Student::where('invite_code', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new RuntimeException('Impossible de générer un code d\'invitation unique après plusieurs tentatives.');
    }

    private function randomCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }

    /**
     * Si le parent possède son propre profil Student, on matérialise le lien
     * dans student_family_links (sémantique "parent").
     */
    private function maybeAttachFamilyLink(Student $child, User $parent): void
    {
        $parentStudent = Student::where('user_id', $parent->id)
            ->where('id', '!=', $child->id)
            ->orderBy('id')
            ->first();

        if (! $parentStudent) {
            return;
        }

        $this->insertFamilyLinkIfMissing($parentStudent, $child, 'parent', $parent);
    }

    private function insertFamilyLinkIfMissing(Student $primary, Student $linked, ?string $relationshipType, User $by): void
    {
        $alreadyLinked = DB::table('student_family_links')
            ->where(function ($q) use ($primary, $linked) {
                $q->where('primary_student_id', $primary->id)
                    ->where('linked_student_id', $linked->id);
            })
            ->orWhere(function ($q) use ($primary, $linked) {
                $q->where('primary_student_id', $linked->id)
                    ->where('linked_student_id', $primary->id);
            })
            ->exists();

        if ($alreadyLinked) {
            return;
        }

        DB::table('student_family_links')->insert([
            'primary_student_id' => $primary->id,
            'linked_student_id' => $linked->id,
            'relationship_type' => $relationshipType,
            'created_by' => $by->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * L'élève quitte un compte : retire ses liens de fusion avec les élèves de tous les
     * comptes du groupe fusionné de ce compte (sinon ces foyers le verraient encore).
     */
    private function detachMergeLinksFromGroup(int $studentId, int $previousUserId): void
    {
        $previous = User::find($previousUserId);
        if (! $previous) {
            return;
        }

        $groupStudentIds = Student::whereIn('user_id', $previous->householdAccountIds())
            ->where('id', '!=', $studentId)
            ->pluck('id')
            ->all();

        if ($groupStudentIds === []) {
            return;
        }

        DB::table('student_family_links')
            ->where('relationship_type', self::MERGE_RELATIONSHIP)
            ->where(function ($q) use ($studentId, $groupStudentIds) {
                $q->where(function ($q) use ($studentId, $groupStudentIds) {
                    $q->whereIn('primary_student_id', $groupStudentIds)->where('linked_student_id', $studentId);
                })->orWhere(function ($q) use ($studentId, $groupStudentIds) {
                    $q->where('primary_student_id', $studentId)->whereIn('linked_student_id', $groupStudentIds);
                });
            })
            ->delete();
    }

    /**
     * Supprime les liens family entre l'enfant dissocié et l'ancien parent.
     */
    private function detachFamilyLinks(int $childStudentId, int $previousParentUserId): void
    {
        $parentStudentIds = Student::where('user_id', $previousParentUserId)
            ->pluck('id')
            ->all();

        if ($parentStudentIds === []) {
            return;
        }

        DB::table('student_family_links')
            ->where(function ($q) use ($childStudentId, $parentStudentIds) {
                $q->whereIn('primary_student_id', $parentStudentIds)
                    ->where('linked_student_id', $childStudentId);
            })
            ->orWhere(function ($q) use ($childStudentId, $parentStudentIds) {
                $q->where('primary_student_id', $childStudentId)
                    ->whereIn('linked_student_id', $parentStudentIds);
            })
            ->delete();
    }
}
