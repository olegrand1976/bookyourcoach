<?php

namespace App\Http\Resources;

use App\Models\PlanningCompactionProposal;
use App\Services\LessonCalendarDate;
use App\Services\PlanningCompactionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlanningCompactionProposal
 */
class PlanningCompactionProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(PlanningCompactionService::class);
        $deadline = $service->applyDeadline($this->resource);
        $canApply = in_array($this->status, [
            PlanningCompactionProposal::STATUS_PROPOSED,
            PlanningCompactionProposal::STATUS_PARTIALLY_APPLIED,
        ], true) && $this->resource->hasPendingChanges() && now()->lessThan($deadline);

        return [
            'id' => $this->id,
            'date' => $this->lesson_date->format('Y-m-d'),
            'status' => $this->status,
            'max_changes' => (int) $this->max_changes,
            'lessons_count' => (int) $this->lessons_count,
            'current_gap_minutes' => (int) $this->current_gap_minutes,
            'current_gap_amount' => (float) $this->current_gap_amount,
            'proposed_gap_minutes' => (int) $this->proposed_gap_minutes,
            'proposed_gap_amount' => (float) $this->proposed_gap_amount,
            'gain_amount' => $this->resource->gainAmount(),
            'changes' => $service->describe($this->resource),
            'computed_at' => $this->computed_at?->toIso8601String(),
            'mailed_at' => $this->mailed_at?->toIso8601String(),
            'applied_at' => $this->applied_at?->toIso8601String(),
            'apply_deadline' => $deadline->timezone(LessonCalendarDate::timezone())->format('Y-m-d H:i'),
            'can_apply' => $canApply,
        ];
    }
}
