<?php

namespace App\Services\Mailbox;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Envoi par le serveur SMTP du fournisseur de la boîte (symfony/mailer) : SSL/TLS direct
 * (465, MX Plan) ou STARTTLS exigé (587, Email Pro), certificat vérifié, aucun journal du
 * protocole.
 */
class SymfonySmtpGateway implements SmtpGateway
{
    public function __construct(private readonly int $timeoutSeconds = 30) {}

    public function send(SmtpCredentials $credentials, Email $email): string
    {
        $implicitTls = $credentials->encryption === SmtpCredentials::SSL;
        $transport = new EsmtpTransport($credentials->host, $credentials->port, $implicitTls);
        if (! $implicitTls) {
            // STARTTLS obligatoire : jamais d'identifiants en clair.
            $transport->setRequireTls(true);
        }
        $transport->setUsername($credentials->username);
        $transport->setPassword($credentials->password());

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout($this->timeoutSeconds);
        }

        try {
            $sent = $transport->send($email, Envelope::create($email));
        } catch (TransportExceptionInterface $e) {
            throw $this->translate($e);
        } catch (Throwable $e) {
            throw SmtpException::rejected($e);
        } finally {
            try {
                $transport->stop();
            } catch (Throwable) {
                // Connexion déjà fermée.
            }
        }

        if ($sent === null) {
            throw SmtpException::rejected();
        }

        return $sent->toString();
    }

    private function translate(TransportExceptionInterface $e): SmtpException
    {
        $code = $e instanceof TransportException ? $e->getCode() : 0;
        $text = strtolower($e->getMessage());

        if (in_array($code, [530, 534, 535], true) || str_contains($text, 'authenticat')) {
            return SmtpException::authentication($e);
        }
        if ($code === 0 && (str_contains($text, 'connection') || str_contains($text, 'timed out') || str_contains($text, 'tls'))) {
            return SmtpException::unreachable($e);
        }

        return SmtpException::rejected($e);
    }
}
