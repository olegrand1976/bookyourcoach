<?php

namespace App\Services\Mailbox;

use Symfony\Component\Mime\Email;

/**
 * Envoi SMTP (port) : implémenté par SymfonySmtpGateway, remplacé par un faux dans les
 * tests (aucun accès réseau, aucun e-mail réel).
 */
interface SmtpGateway
{
    /**
     * Envoie le message et renvoie sa forme brute telle qu'envoyée (RFC 5322), à
     * déposer dans « Envoyés ».
     *
     * @throws SmtpException
     */
    public function send(SmtpCredentials $credentials, Email $email): string;
}
