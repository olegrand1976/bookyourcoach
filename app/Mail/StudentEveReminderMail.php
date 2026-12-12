<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Rappel de la veille au soir à l'élève (ou au foyer) : cours du lendemain, heure et moniteur.
 */
class StudentEveReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{name: string, lessons: list<array{student: string, start: string, end: string, teacher: string}>}  $recipient
     */
    public function __construct(
        public string $clubName,
        public string $dateLabel,
        public array $recipient,
        // Programme modifié après l'envoi des rappels (proposition de planning validée tard) : objet « Modification ».
        public bool $updated = false,
    ) {}

    public function envelope(): Envelope
    {
        $first = $this->recipient['lessons'][0]['start'] ?? '';
        $what = count($this->recipient['lessons']) > 1 ? 'Vos cours de demain' : 'Votre cours de demain';

        if ($this->updated) {
            return new Envelope(subject: "[Modification] Changement de moniteur — {$this->dateLabel} — {$this->clubName}");
        }

        return new Envelope(
            subject: "Rappel : {$what} à {$first} ({$this->dateLabel}) — {$this->clubName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.student-eve-reminder',
            with: ['clubName' => $this->clubName, 'dateLabel' => $this->dateLabel, 'recipient' => $this->recipient, 'updated' => $this->updated],
        );
    }
}
