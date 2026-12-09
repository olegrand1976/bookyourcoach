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
        ];
    }
}
