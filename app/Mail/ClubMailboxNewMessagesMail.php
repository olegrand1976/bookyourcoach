<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Nouveaux e-mails dans la boîte commune du club, pour un responsable (immédiat regroupé
 * ou récapitulatif quotidien). Expéditeur et sujet au plus : jamais le corps des e-mails,
 * qui se lit dans activibe.
 */
class ClubMailboxNewMessagesMail extends Mailable
{
    use Queueable, SerializesModels;

    public const IMMEDIATE = 'immediate';

    public const DAILY = 'daily';

    /**
     * @param  list<array{from: string, subject: string}>  $lines
     */
    public function __construct(
        public string $kind,
        public string $clubName,
        public string $mailboxAddress,
        public int $total,
        public array $lines,
        public ?string $url = null,
    ) {}

    public function envelope(): Envelope
    {
        $label = $this->total === 1 ? '1 nouvel e-mail' : $this->total.' nouveaux e-mails';

        return new Envelope(
            subject: $this->kind === self::DAILY
                ? sprintf('[activibe] Récapitulatif de la boîte du club : %s — %s', $label, $this->clubName)
                : sprintf('[activibe] %s dans la boîte du club — %s', ucfirst($label), $this->clubName),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.club-mailbox-new-messages',
            with: [
                'kind' => $this->kind,
                'clubName' => $this->clubName,
                'mailboxAddress' => $this->mailboxAddress,
                'total' => $this->total,
                'lines' => $this->lines,
                'url' => $this->url,
            ],
        );
    }
}
