<?php

namespace App\Http\Resources;

use App\Models\ClubPayrollSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Résumé d'une validation de mois de paie (sans le détail figé) : badge « Validé le … par … »
 * et historique des dévalidations.
 *
 * @mixin ClubPayrollSnapshot
 */
class ClubPayrollSnapshotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'year' => $this->year,
            'month' => $this->month,
            'status' => $this->is_current ? 'validated' : 'revoked',
            'calculation_version' => $this->calculation_version,
            'teachers_count' => $this->teachers_count,
            'total_commissions_dcl' => round((float) $this->total_commissions_dcl, 2),
            'total_commissions_ndcl' => round((float) $this->total_commissions_ndcl, 2),
            'total_a_payer' => round((float) $this->total_a_payer, 2),
            'validated_at' => $this->validated_at?->toIso8601String(),
            'validated_by_name' => $this->validated_by_name,
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'revoked_by_name' => $this->revoked_by_name,
            'revocation_reason' => $this->revocation_reason,
        ];
    }
}
