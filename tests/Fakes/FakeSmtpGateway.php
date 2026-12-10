<?php

namespace Tests\Fakes;

use App\Services\Mailbox\SmtpCredentials;
use App\Services\Mailbox\SmtpException;
use App\Services\Mailbox\SmtpGateway;
use Symfony\Component\Mime\Email;

/**
 * Serveur SMTP simulé : aucun accès réseau, aucun e-mail réel. Garde les messages
 * « envoyés » pour les vérifier.
 */
class FakeSmtpGateway implements SmtpGateway
{
    /** @var list<array{credentials: SmtpCredentials, email: Email, raw: string}> */
    public array $sent = [];

    public ?SmtpException $failWith = null;

    public function send(SmtpCredentials $credentials, Email $email): string
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        $raw = $email->toString();
        $this->sent[] = ['credentials' => $credentials, 'email' => $email, 'raw' => $raw];

        return $raw;
    }

    public function last(): ?Email
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)]['email'];
    }
}
