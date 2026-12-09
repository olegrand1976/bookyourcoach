<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Envoi d'un rapport de prestations à contrôler à un enseignant (journal, jamais écrasé).
 *
 * @property int $id
 * @property int $club_id
 * @property int $teacher_id
 * @property int $year
 * @property int $month
 * @property string $version
 * @property string $status
 * @property ?string $file_content base64 du fichier envoyé
 */
class ClubPayrollReportSend extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'club_id',
        'teacher_id',
        'year',
        'month',
        'version',
        'club_payroll_snapshot_id',
        'recipient_email',
        'deadline',
        'status',
        'error_message',
        'total_a_payer',
        'file_name',
        'file_content',
        'sent_by_user_id',
        'sent_by_name',
        'generated_at',
        'sent_at',
    ];

    /** Le fichier n'est jamais renvoyé dans une liste JSON : téléchargement à part. */
    protected $hidden = ['file_content'];

    protected $casts = [
        'club_id' => 'integer',
        'teacher_id' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'club_payroll_snapshot_id' => 'integer',
        'sent_by_user_id' => 'integer',
        'total_a_payer' => 'float',
        'deadline' => 'date',
        'generated_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function scopeForClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }

    public function scopeForPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('year', $year)->where('month', $month);
    }
}
