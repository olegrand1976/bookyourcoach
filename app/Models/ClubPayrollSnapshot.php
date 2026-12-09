<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Instantané d'un mois de paie validé par le club (Q378 = b, 09/12/2026).
 *
 * is_current = true : instantané en vigueur, relu tel quel par l'écran « Paie », l'export et
 * les commandes ; is_current = null : validation retirée (historique, jamais écrasé).
 *
 * @property int $id
 * @property int $club_id
 * @property int $year
 * @property int $month
 * @property bool|null $is_current
 * @property array $statistics
 * @property array $payload
 */
class ClubPayrollSnapshot extends Model
{
    public const METHOD_PASSWORD = 'password';

    public const METHOD_TOTP = 'totp';

    protected $fillable = [
        'club_id',
        'year',
        'month',
        'is_current',
        'calculation_version',
        'teachers_count',
        'total_commissions_dcl',
        'total_commissions_ndcl',
        'total_a_payer',
        'statistics',
        'payload',
        'validated_by_user_id',
        'validated_by_name',
        'validated_at',
        'validation_confirmation_method',
        'revoked_by_user_id',
        'revoked_by_name',
        'revoked_at',
        'revocation_reason',
        'revocation_confirmation_method',
    ];

    protected $casts = [
        'club_id' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'is_current' => 'boolean',
        'teachers_count' => 'integer',
        'total_commissions_dcl' => 'float',
        'total_commissions_ndcl' => 'float',
        'total_a_payer' => 'float',
        'statistics' => 'array',
        'payload' => 'array',
        'validated_by_user_id' => 'integer',
        'revoked_by_user_id' => 'integer',
        'validated_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    /** Toujours filtrer par club : la table est cloisonnée par club_id. */
    public function scopeForClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    public function scopeForPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('year', $year)->where('month', $month);
    }
}
