<?php

namespace App\Services\Mailbox;

use RuntimeException;

/** Donnée métier refusée (champ, message lisible) : renvoyée en 422. */
final class MailboxWorkflowException extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
