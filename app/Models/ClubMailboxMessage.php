<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Copie d'un e-mail de la boîte de réception (INBOX) d'une boîte commune de club.
 * Corps et en-têtes copiés ; pièces jointes seulement listées (contenu lu à la demande).
 */
class ClubMailboxMessage extends Model
{
    public const STATUS_TODO = 'todo';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DONE = 'done';

    public const STATUSES = [self::STATUS_TODO, self::STATUS_IN_PROGRESS, self::STATUS_DONE];

    public const STATUS_LABELS = [
        self::STATUS_TODO => 'À traiter',
        self::STATUS_IN_PROGRESS => 'En cours',
        self::STATUS_DONE => 'Traité',
    ];

    protected $attributes = [
        'status' => self::STATUS_TODO,
    ];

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
        'status',
        'status_changed_at',
        'status_changed_by_user_id',
        'assigned_user_id',
        'assigned_at',
        'note',
        'note_updated_at',
        'note_updated_by_user_id',
        'student_id',
        'lesson_id',
        'answered_at',
        'answered_by_user_id',
        'reply_to_addresses',
        'references_header',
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
        'status_changed_at' => 'datetime',
        'status_changed_by_user_id' => 'integer',
        'assigned_user_id' => 'integer',
        'assigned_at' => 'datetime',
        'note_updated_at' => 'datetime',
        'note_updated_by_user_id' => 'integer',
        'student_id' => 'integer',
        'lesson_id' => 'integer',
        'answered_at' => 'datetime',
        'answered_by_user_id' => 'integer',
        'reply_to_addresses' => 'array',
    ];

    /** Données métier propres à activibe (la boîte ne les connaît pas), reprises par Message-ID. */
    public const WORKFLOW_FIELDS = [
        'status', 'status_changed_at', 'status_changed_by_user_id', 'assigned_user_id', 'assigned_at',
        'note', 'note_updated_at', 'note_updated_by_user_id', 'student_id', 'lesson_id',
        'answered_at', 'answered_by_user_id',
    ];

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(ClubMailbox::class, 'club_mailbox_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(ClubMailboxSentMessage::class, 'source_message_id');
    }

    /** Cloisonnement : toute lecture passe par le club. */
    public function scopeForClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }
}
