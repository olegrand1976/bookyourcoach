<?php

namespace App\Http\Requests\ClubMailbox;

use App\Models\ClubMailboxSentMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Envoi par la boîte commune (lot 3). Pas de confirmation forte (répondre est un geste
 * courant) ; plafonds de fréquence sur la route. Destinataires, taille et pièces bornés.
 */
class SendClubMailboxMessageRequest extends FormRequest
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
        $maxRecipients = max(1, (int) config('bookyourcoach.mailbox.send_max_recipients', 30));
        $maxFiles = max(1, (int) config('bookyourcoach.mailbox.send_max_attachments', 10));
        $maxFileKb = (int) ceil(((int) config('bookyourcoach.mailbox.send_attachment_max_bytes', 10 * 1024 * 1024)) / 1024);

        return [
            'kind' => ['required', 'string', Rule::in(ClubMailboxSentMessage::KINDS)],
            'source_message_id' => ['nullable', 'integer', 'min:1', 'required_unless:kind,'.ClubMailboxSentMessage::KIND_NEW],
            'to' => ['required', 'array', 'min:1', 'max:'.$maxRecipients],
            'to.*' => ['required', 'string', 'email:rfc', 'max:320'],
            'cc' => ['sometimes', 'array', 'max:'.$maxRecipients],
            'cc.*' => ['required', 'string', 'email:rfc', 'max:320'],
            'subject' => ['required', 'string', 'max:500'],
            'body_html' => ['nullable', 'string', 'max:200000'],
            'quote' => ['sometimes', 'boolean'],
            'include_attachments' => ['sometimes', 'boolean'],
            'mark_done' => ['sometimes', 'boolean'],
            'attachments' => ['sometimes', 'array', 'max:'.$maxFiles],
            'attachments.*' => ['file', 'max:'.$maxFileKb],
        ];
    }

    public function messages(): array
    {
        return [
            'to.required' => 'Indiquez au moins un destinataire.',
            'to.*.email' => 'Adresse e-mail invalide.',
            'cc.*.email' => 'Adresse e-mail invalide (copie).',
            'subject.required' => 'Indiquez un sujet.',
            'attachments.*.max' => 'Pièce jointe trop lourde.',
            'attachments.max' => 'Trop de pièces jointes.',
        ];
    }

    /**
     * @return array{kind: string, to: list<string>, cc: list<string>, subject: string, body_html: ?string, quote: bool, include_attachments: bool, mark_done: bool}
     */
    public function sendInput(): array
    {
        return [
            'kind' => (string) $this->validated('kind'),
            'to' => array_values((array) $this->validated('to', [])),
            'cc' => array_values((array) $this->validated('cc', [])),
            'subject' => (string) $this->validated('subject'),
            'body_html' => $this->validated('body_html'),
            'quote' => $this->boolean('quote', true),
            'include_attachments' => $this->boolean('include_attachments', true),
            'mark_done' => $this->boolean('mark_done'),
        ];
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('attachments', [])));
    }
}
