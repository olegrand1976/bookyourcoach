<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Appartenance d'un élève à un club : inscription (club_students) ou club principal de
 * la fiche (students.club_id, anciennes données sans ligne d'inscription).
 */
final class ClubMembership
{
    /**
     * @param  array<int, int|string>  $studentIds
     * @return array<int, int> élèves de la liste inscrits dans le club
     */
    public static function studentIdsInClub(array $studentIds, int $clubId): array
    {
        $ids = array_values(array_unique(array_map('intval', $studentIds)));
        if ($ids === []) {
            return [];
        }

        return DB::table('students')
            ->whereIn('id', $ids)
            ->where(fn (Builder $q) => self::belongsTo($q, $clubId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function studentBelongsToClub(int $studentId, int $clubId): bool
    {
        return self::studentIdsInClub([$studentId], $clubId) !== [];
    }

    /**
     * Premier club de la liste dans lequel l'élève est inscrit, ou null.
     *
     * @param  iterable<int, int|string>  $clubIds
     */
    public static function firstSharedClub(int $studentId, iterable $clubIds): ?int
    {
        foreach ($clubIds as $clubId) {
            if (self::studentBelongsToClub($studentId, (int) $clubId)) {
                return (int) $clubId;
            }
        }

        return null;
    }

    private static function belongsTo(Builder $q, int $clubId): void
    {
        $q->where('students.club_id', $clubId)
            ->orWhereExists(fn (Builder $e) => $e->select(DB::raw(1))
                ->from('club_students')
                ->whereColumn('club_students.student_id', 'students.id')
                ->where('club_students.club_id', $clubId));
    }
}
