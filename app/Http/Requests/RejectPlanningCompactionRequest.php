<?php

namespace App\Http\Requests;

/**
 * Refus d'un changement (ou groupe de changements liés) de la proposition : ses cours gardent leur moniteur.
 */
class RejectPlanningCompactionRequest extends PlanningCompactionDateRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'group' => ['required', 'integer', 'min:1'],
        ];
    }
}
