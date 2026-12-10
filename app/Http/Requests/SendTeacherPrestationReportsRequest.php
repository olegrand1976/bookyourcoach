<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi des rapports de prestations à contrôler : enseignants choisis (tous ceux du mois si vide)
 * et date facultative avant laquelle signaler une erreur. Le droit (admin du club) et l'appartenance
 * des enseignants au mois du club sont vérifiés par le contrôleur.
 */
class SendTeacherPrestationReportsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'teacher_ids' => ['nullable', 'array', 'max:200'],
            'teacher_ids.*' => ['integer', 'min:1', 'distinct'],
            'deadline' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ];
    }

    public function messages(): array
    {
        return [
            'deadline.date_format' => 'La date limite doit être au format AAAA-MM-JJ.',
            'deadline.after_or_equal' => 'La date limite ne peut pas être passée.',
            'deadline.before_or_equal' => 'La date limite doit être dans l\'année qui vient.',
            'teacher_ids.max' => 'Trop d\'enseignants en une fois (200 au plus).',
        ];
    }
}
