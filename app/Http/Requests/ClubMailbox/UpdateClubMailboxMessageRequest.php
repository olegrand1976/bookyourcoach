<?php

namespace App\Http\Requests\ClubMailbox;

use App\Models\ClubMailboxMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Métier d'un e-mail (lot 2) : seuls les champs envoyés changent. L'appartenance au
 * club du responsable, de l'élève et du cours est contrôlée par MailboxWorkflowService.
 */
class UpdateClubMailboxMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(ClubMailboxMessage::STATUSES)],
            'assigned_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'student_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'lesson_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'Statut inconnu (à traiter, en cours ou traité).',
            'note.max' => 'La note fait 2 000 caractères au plus.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return array_intersect_key($this->validated(), array_flip(['status', 'assigned_user_id', 'note', 'student_id', 'lesson_id']));
    }
}
