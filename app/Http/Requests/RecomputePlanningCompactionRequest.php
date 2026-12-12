<?php

namespace App\Http\Requests;

/**
 * Recalcul de la proposition, avec éventuellement un nouveau plafond de changements par jour (0 = plus de proposition).
 */
class RecomputePlanningCompactionRequest extends PlanningCompactionDateRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'max_changes' => ['sometimes', 'integer', 'min:0', 'max:20'],
        ];
    }
}
