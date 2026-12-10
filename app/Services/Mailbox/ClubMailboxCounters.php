<?php

namespace App\Services\Mailbox;

use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\User;

/**
 * Compteurs de la boîte commune (pastille du menu et du tableau de bord, filtres de la
 * boîte) : une seule requête, filtrée par club et par boîte.
 */
class ClubMailboxCounters
{
    /**
     * @return array{total: int, unread: int, todo: int, in_progress: int, done: int, open: int, assigned_to_me: int, linked: int}
     */
    public function for(ClubMailbox $mailbox, User $user): array
    {
        $done = ClubMailboxMessage::STATUS_DONE;

        $row = ClubMailboxMessage::query()
            ->forClub($mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when read_at is null then 1 else 0 end) as unread')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as todo', [ClubMailboxMessage::STATUS_TODO])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as in_progress', [ClubMailboxMessage::STATUS_IN_PROGRESS])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as done', [$done])
            ->selectRaw('sum(case when assigned_user_id = ? and status <> ? then 1 else 0 end) as assigned_to_me', [$user->id, $done])
            ->selectRaw('sum(case when student_id is not null or lesson_id is not null then 1 else 0 end) as linked')
            ->toBase()
            ->first();

        $todo = (int) ($row->todo ?? 0);
        $inProgress = (int) ($row->in_progress ?? 0);

        return [
            'total' => (int) ($row->total ?? 0),
            'unread' => (int) ($row->unread ?? 0),
            'todo' => $todo,
            'in_progress' => $inProgress,
            'done' => (int) ($row->done ?? 0),
            'open' => $todo + $inProgress,
            'assigned_to_me' => (int) ($row->assigned_to_me ?? 0),
            'linked' => (int) ($row->linked ?? 0),
        ];
    }
}
