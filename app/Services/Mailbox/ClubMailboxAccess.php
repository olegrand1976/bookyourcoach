<?php

namespace App\Services\Mailbox;

use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Qui voit la boîte commune : les responsables du club seulement (rôle owner,
 * manager ou admin dans club_user, ou is_admin). Un compte club simple membre, un
 * enseignant ou un élève n'y a pas accès.
 */
class ClubMailboxAccess
{
    public function adminClub(?User $user): ?Club
    {
        if ($user === null) {
            return null;
        }

        $club = $user->getFirstClub();
        if (! $club instanceof Club) {
            return null;
        }

        $isAdmin = DB::table('club_user')
            ->where('club_id', $club->id)
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereIn('role', User::CLUB_MANAGER_ROLES)->orWhere('is_admin', true);
            })
            ->exists();

        return $isAdmin ? $club : null;
    }
}
