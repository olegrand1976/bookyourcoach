<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'un envoi fait depuis activibe par la boîte commune du club (qui, quand,
 * à qui, quel sujet). Le corps n'est pas gardé : la copie est dans « Envoyés » de la boîte.
 */
class ClubMailboxSentMessage extends Model
{
    public const KIND_NEW = 'new';

    public const KIND_REPLY = 'reply';

    public const KIND_REPLY_ALL = 'reply_all';

    public const KIND_FORWARD = 'forward';

    public const KINDS = [self::KIND_NEW, self::KIND_REPLY, self::KIND_REPLY_ALL, self::KIND_FORWARD];

    public const KIND_LABELS = [
        self::KIND_NEW => 'Nouveau message',
        self::KIND_REPLY => 'Réponse',
        self::KIND_REPLY_ALL => 'Réponse à tous',
        self::KIND_FORWARD => 'Transfert',
    ];

    protected $fillable = [
        'club_id',
        'club_mailbox_id',
        'user_id',
        'source_message_id',
        'kind',
        'message_id',
        'subject',
        'to_addresses',
        'cc_addresses',
        'attachments_count',
        'size',
        'copied_to_sent',
        'sent_at',
    ];

    protected $casts = [
        'club_id' => 'integer',
        'club_mailbox_id' => 'integer',
        'user_id' => 'integer',
        'source_message_id' => 'integer',
        'to_addresses' => 'array',
        'cc_addresses' => 'array',
        'attachments_count' => 'integer',
        'size' => 'integer',
        'copied_to_sent' => 'boolean',
        'sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }
}
