<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Copie d'un e-mail de la boîte de réception (INBOX) d'une boîte commune de club.
 * Corps et en-têtes copiés ; pièces jointes seulement listées (contenu lu à la demande).
 */
class ClubMailboxMessage extends Model
{
    protected $fillable = [
        'club_id',
        'club_mailbox_id',
        'folder',
        'uid_validity',
        'uid',
        'message_id',
        'subject',
        'from_email',
        'from_name',
        'to_addresses',
        'cc_addresses',
        'received_at',
        'snippet',
        'body_text',
        'body_html',
        'body_truncated',
        'attachments',
        'size',
        'read_at',
        'read_by_user_id',
    ];

    protected $casts = [
        'club_id' => 'integer',
        'club_mailbox_id' => 'integer',
        'uid_validity' => 'integer',
        'uid' => 'integer',
        'to_addresses' => 'array',
        'cc_addresses' => 'array',
        'received_at' => 'datetime',
        'body_truncated' => 'boolean',
        'attachments' => 'array',
        'size' => 'integer',
        'read_at' => 'datetime',
        'read_by_user_id' => 'integer',
    ];

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(ClubMailbox::class, 'club_mailbox_id');
    }

    /** Cloisonnement : toute lecture passe par le club. */
    public function scopeForClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }
}
