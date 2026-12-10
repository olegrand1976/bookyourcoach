<?php

namespace App\Http\Requests\ClubMailbox;

use Illuminate\Foundation\Http\FormRequest;

class IndexClubMailboxMessagesRequest extends FormRequest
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
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'unread' => ['sometimes', 'boolean'],
            // Lot 2 : statut (« open » = à traiter ou en cours), attribution, rattachement.
            'status' => ['sometimes', 'nullable', 'string', 'in:todo,in_progress,done,open'],
            'assigned' => ['sometimes', 'nullable', 'string', 'in:me,none,any'],
            'linked' => ['sometimes', 'boolean'],
        ];
    }
}
