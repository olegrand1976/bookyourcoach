<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Proposition de planning de la veille : échanges de moniteurs à heure égale pour réduire l'attente payée entre cours.
 * Voir App\Services\PlanningCompactionService et docs/VEILLE_PLANNING.md.
 */
class PlanningCompactionProposal extends Model
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_PARTIALLY_APPLIED = 'partially_applied';

    public const STATUS_NO_GAIN = 'no_gain';

    public const STATUS_TOO_COMPLEX = 'too_complex';

    protected $fillable = [
        'club_id',
        'lesson_date',
        'status',
        'max_changes',
        'lessons_count',
        'current_gap_minutes',
        'current_gap_amount',
        'proposed_gap_minutes',
        'proposed_gap_amount',
        'reassignments',
        'computed_at',
        'mailed_at',
        'applied_at',
        'applied_by_user_id',
    ];

    protected $casts = [
        'lesson_date' => 'date:Y-m-d',
        'max_changes' => 'integer',
        'lessons_count' => 'integer',
        'current_gap_minutes' => 'integer',
        'current_gap_amount' => 'decimal:2',
        'proposed_gap_minutes' => 'integer',
        'proposed_gap_amount' => 'decimal:2',
        'reassignments' => 'array',
        'computed_at' => 'datetime',
        'mailed_at' => 'datetime',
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

    public function gainAmount(): float
    {
        return round((float) $this->current_gap_amount - (float) $this->proposed_gap_amount, 2);
    }

    public function hasPendingChanges(): bool
    {
        return collect($this->reassignments ?? [])->contains(fn (array $c) => empty($c['applied_at']));
    }
}
