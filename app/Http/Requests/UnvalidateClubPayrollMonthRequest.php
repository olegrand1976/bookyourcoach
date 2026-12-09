<?php

namespace App\Http\Requests;

/**
 * Dévalidation d'un mois de paie : même confirmation forte que la validation, et un motif
 * obligatoire (journalisé avec l'instantané retiré, qui reste en historique).
 */
class UnvalidateClubPayrollMonthRequest extends ValidateClubPayrollMonthRequest
{
    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'reason.required' => 'Indiquez le motif de la dévalidation.',
            'reason.min' => 'Le motif doit faire au moins 5 caractères.',
            'reason.max' => 'Le motif ne peut pas dépasser 1000 caractères.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}
