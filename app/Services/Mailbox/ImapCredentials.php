<?php

namespace App\Services\Mailbox;

use SensitiveParameter;

/**
 * Paramètres de connexion IMAP. Le mot de passe n'apparaît ni dans var_dump, ni dans
 * une trace d'exception, ni dans une sérialisation.
 */
final class ImapCredentials
{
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
        throw new \LogicException('Les paramètres de connexion IMAP ne se sérialisent pas.');
    }
}
