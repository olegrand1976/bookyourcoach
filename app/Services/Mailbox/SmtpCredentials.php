<?php

namespace App\Services\Mailbox;

use SensitiveParameter;

/**
 * Paramètres d'envoi SMTP (même boîte, mêmes identifiants que l'IMAP). Le mot de passe
 * n'apparaît ni dans var_dump, ni dans une trace d'exception, ni dans une sérialisation.
 */
final class SmtpCredentials
{
    public const SSL = 'ssl';

    public const STARTTLS = 'starttls';

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $encryption,
        public readonly string $username,
        #[SensitiveParameter] private readonly string $password,
    ) {}

    public function password(): string
    {
        return $this->password;
    }

    public function __debugInfo(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'encryption' => $this->encryption,
            'username' => $this->username,
            'password' => '***',
        ];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Les paramètres d\'envoi SMTP ne se sérialisent pas.');
    }
}
