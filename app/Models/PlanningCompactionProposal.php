<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Proposition de planning d'un jour : changements de moniteur à heure égale qui réduisent le coût des moniteurs.
 * Recalculée sur le planning actuel ; les refus et validations du club sont conservés.
 * Voir App\Services\PlanningCompactionService et docs/VEILLE_PLANNING.md.
 */
class PlanningCompactionProposal extends Model
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_NO_GAIN = 'no_gain';

    public const STATUS_TOO_COMPLEX = 'too_complex';

    protected $fillable = [
        'club_id',
        'lesson_date',
        'status',
        'max_changes',
        'lessons_count',
        'revenue_amount',
        'current_lessons_pay_amount',
        'current_gap_minutes',
        'current_gap_amount',
        'proposed_lessons_pay_amount',
        'proposed_gap_minutes',
        'proposed_gap_amount',
        'reassignments',
        'teacher_effects',
        'rejected_lesson_ids',
        'applied_lesson_ids',
        'computed_at',
        'mailed_fingerprint',
        'mail_count',
        'mailed_at',
        'recap_sent_at',
        'checked_planning_fingerprint',
        'applied_at',
        'applied_by_user_id',
    ];

    protected $casts = [
        'lesson_date' => 'date:Y-m-d',
        'max_changes' => 'integer',
        'lessons_count' => 'integer',
        'revenue_amount' => 'decimal:2',
        'current_lessons_pay_amount' => 'decimal:2',
        'current_gap_minutes' => 'integer',
        'current_gap_amount' => 'decimal:2',
        'proposed_lessons_pay_amount' => 'decimal:2',
        'proposed_gap_minutes' => 'integer',
        'proposed_gap_amount' => 'decimal:2',
        'reassignments' => 'array',
        'teacher_effects' => 'array',
        'rejected_lesson_ids' => 'array',
        'applied_lesson_ids' => 'array',
        'computed_at' => 'datetime',
        'mail_count' => 'integer',
        'mailed_at' => 'datetime',
        'recap_sent_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_user_id');
    }

    public function currentCost(): float
    {
        return round((float) $this->current_lessons_pay_amount + (float) $this->current_gap_amount, 2);
    }

    public function proposedCost(): float
    {
        return round((float) $this->proposed_lessons_pay_amount + (float) $this->proposed_gap_amount, 2);
    }

    /** Minutes d'attente payée en moins si tous les changements en attente sont validés (critère de la proposition). */
    public function savingMinutes(): int
    {
        return max(0, (int) $this->current_gap_minutes - (int) $this->proposed_gap_minutes);
    }

    /** Effet sur le coût des moniteurs si tous les changements sont validés (positif = moins cher), pour information. */
    public function savingAmount(): float
    {
        return round($this->currentCost() - $this->proposedCost(), 2);
    }
}
