<?php

namespace App\Services\Mailbox;

use RuntimeException;

/** Envoi refusé avant d'atteindre le serveur (message lisible, statut HTTP). */
final class MailboxSendException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
