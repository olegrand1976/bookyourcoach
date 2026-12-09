<?php

namespace App\Http\Requests\ClubMailbox;

use Illuminate\Validation\Rule;

/**
 * Connexion de la boîte commune du club : réglages IMAP, mot de passe de la boîte
 * (« mailbox_password », jamais renvoyé ni journalisé) et confirmation forte du
 * compte (« password » ou « code », comme pour les congés du club).
 */
class ConnectClubMailboxRequest extends ConfirmMailboxActionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'email_address' => ['required', 'string', 'email:rfc', 'max:320'],
            'imap_host' => ['required', 'string', 'max:255', Rule::in(config('bookyourcoach.mailbox.allowed_hosts', []))],
            'imap_port' => ['required', 'integer', Rule::in(config('bookyourcoach.mailbox.allowed_ports', [993]))],
            'username' => ['nullable', 'string', 'max:320'],
            'mailbox_password' => ['required', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email_address' => is_string($this->input('email_address')) ? trim($this->input('email_address')) : $this->input('email_address'),
            'imap_host' => is_string($this->input('imap_host')) ? strtolower(trim($this->input('imap_host'))) : $this->input('imap_host'),
            'username' => is_string($this->input('username')) ? trim($this->input('username')) : $this->input('username'),
        ]);
    }

    /**
     * Réglages hors secrets.
     *
     * @return array{email_address: string, imap_host: string, imap_port: int, username: string}
     */
    public function settings(): array
    {
        $email = (string) $this->validated('email_address');

        return [
            'email_address' => $email,
            'imap_host' => (string) $this->validated('imap_host'),
            'imap_port' => (int) $this->validated('imap_port'),
            // OVH : l'identifiant est l'adresse complète.
            'username' => (string) ($this->validated('username') ?: $email),
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'email_address.required' => 'Saisissez l\'adresse de la boîte.',
            'email_address.email' => 'Adresse e-mail invalide.',
            'imap_host.in' => 'Serveur non autorisé. Serveurs acceptés : '.implode(', ', config('bookyourcoach.mailbox.allowed_hosts', [])).'.',
            'imap_port.in' => 'Port non autorisé (IMAP sur SSL/TLS : 993).',
            'mailbox_password.required' => 'Saisissez le mot de passe de la boîte.',
        ];
    }
}
