<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Alerte de sécurité envoyée au titulaire du compte (copie cachée au support) :
 * compte verrouillé après des échecs répétés, ou connexion depuis un accès inconnu.
 */
class SecurityAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public const VERROUILLAGE = 'verrouillage';
    public const NOUVEL_ACCES = 'nouvel_acces';

    public function __construct(
        public string $type,
        public string $firstName,
        public ?string $ip,
        public string $userAgent,
        public ?int $minutes = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->type === self::VERROUILLAGE
                ? 'Votre compte est temporairement verrouillé'
                : 'Nouvelle connexion à votre compte',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.security-alert',
            with: [
                'type' => $this->type,
                'firstName' => $this->firstName,
                'ip' => $this->ip,
                'userAgent' => $this->userAgent,
                'minutes' => $this->minutes,
                'at' => now('Europe/Brussels')->format('d/m/Y à H:i'),
                'resetUrl' => rtrim((string) config('app.frontend_url'), '/') . '/forgot-password',
            ],
        );
    }
}
