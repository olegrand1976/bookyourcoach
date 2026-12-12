<?php

namespace App\Http\Resources;

use App\Models\PlanningCompactionProposal;
use App\Services\PlanningCompactionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Proposition de planning d'un jour, telle que la page de validation l'affiche : minutes d'attente payée en moins (le
 * critère), impact financier pour information (chiffre d'affaires inchangé, coût des moniteurs avant / après), effet par
 * moniteur, changements à valider un par un.
 *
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
        $rows = $service->describe($this->resource);
        $groups = [];
        foreach ($rows as $row) {
            $g = $row['group'];
            $groups[$g] ??= [
                'id' => $g,
                'saving' => $row['group_saving'],
                'wait_delta' => $row['group_wait_delta'],
                'lessons_delta' => $row['group_lessons_delta'],
                'wait_minutes_delta' => $row['group_wait_minutes_delta'],
                'starts_at' => $row['starts_at'],
                'can_apply' => $row['starts_at'] > now()->format('Y-m-d H:i'),
                'changes' => [],
            ];
            $groups[$g]['changes'][] = array_intersect_key($row, array_flip(['lesson_id', 'time', 'students', 'from_teacher', 'to_teacher']));
            $groups[$g]['starts_at'] = min($groups[$g]['starts_at'], $row['starts_at']);
            $groups[$g]['can_apply'] = $groups[$g]['starts_at'] > now()->format('Y-m-d H:i');
        }

        return [
            'id' => $this->id,
            'date' => $this->lesson_date->format('Y-m-d'),
            'status' => $this->status,
            'max_changes' => (int) $this->max_changes,
            'lessons_count' => (int) $this->lessons_count,
            'revenue_amount' => (float) $this->revenue_amount,
            'current' => [
                'lessons_amount' => (float) $this->current_lessons_pay_amount,
                'wait_minutes' => (int) $this->current_gap_minutes,
                'wait_amount' => (float) $this->current_gap_amount,
                'total_amount' => $this->resource->currentCost(),
                'margin_amount' => round((float) $this->revenue_amount - $this->resource->currentCost(), 2),
            ],
            'proposed' => [
                'lessons_amount' => (float) $this->proposed_lessons_pay_amount,
                'wait_minutes' => (int) $this->proposed_gap_minutes,
                'wait_amount' => (float) $this->proposed_gap_amount,
                'total_amount' => $this->resource->proposedCost(),
                'margin_amount' => round((float) $this->revenue_amount - $this->resource->proposedCost(), 2),
            ],
            'saving_minutes' => $this->resource->savingMinutes(),
            'saving_amount' => $this->resource->savingAmount(),
            'groups' => array_values($groups),
            'teachers' => $service->describeTeachers($this->resource),
            'applied_count' => count($this->applied_lesson_ids ?? []),
            'rejected_count' => count($this->rejected_lesson_ids ?? []),
            'computed_at' => $this->computed_at?->toIso8601String(),
            'mailed_at' => $this->mailed_at?->toIso8601String(),
            'mail_count' => (int) $this->mail_count,
        ];
    }
}
