<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Lien d'activation de la double authentification d'un compte administrateur : seul
 * le titulaire de l'adresse peut poser le second facteur (le mot de passe ne suffit pas).
 */
class AdminTwoFactorActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $firstName,
        public string $activationUrl,
        public ?string $ip,
        public string $userAgent,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Activez la double authentification de votre compte administrateur',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-two-factor-activation',
            with: [
                'firstName' => $this->firstName,
                'activationUrl' => $this->activationUrl,
                'ip' => $this->ip,
                'userAgent' => $this->userAgent,
                'requestedAt' => now('Europe/Brussels')->format('d/m/Y à H:i'),
            ],
        );
    }
}
