<?php

namespace App\Http\Requests;

/**
 * Application de la proposition : tous les changements restants, ou seulement certains groupes liés.
 */
class ApplyPlanningCompactionRequest extends PlanningCompactionDateRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'groups' => ['sometimes', 'nullable', 'array', 'max:50'],
            'groups.*' => ['integer', 'min:1'],
        ];
    }
}
