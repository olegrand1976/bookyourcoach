<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Rapport de prestations du mois envoyé à un enseignant pour contrôle (fichier xlsx joint).
 * Réponse adressée au club (reply-to = adresse du club) : l'enseignant signale une erreur en répondant.
 */
class TeacherPrestationReportMail extends Mailable
{
    use Queueable;

    /**
     * @param  array{lessons_count: int, lessons_minutes: int, waiting_minutes: int, total_a_payer: float}  $totals
     */
    public function __construct(
        public string $clubName,
        public string $teacherName,
        public string $periodLabel,
        public bool $validated,
        public bool $currentMonth,
        public ?string $validatedAtLabel,
        public ?string $deadlineLabel,
        public array $totals,
        public string $fileName,
        public string $fileBinary,
        public ?string $clubEmail = null,
        public string $teacherSpaceUrl = '',
    ) {}

    public function envelope(): Envelope
    {
        $envelope = new Envelope(
            subject: "[{$this->clubName}] Vos prestations de {$this->periodLabel} à contrôler",
        );

        if ($this->clubEmail && filter_var($this->clubEmail, FILTER_VALIDATE_EMAIL)) {
            $envelope->replyTo($this->clubEmail, $this->clubName);
        }

        return $envelope;
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.teacher-prestation-report',
            with: [
                'clubName' => $this->clubName,
                'teacherName' => $this->teacherName,
                'periodLabel' => $this->periodLabel,
                'validated' => $this->validated,
                'currentMonth' => $this->currentMonth,
                'validatedAtLabel' => $this->validatedAtLabel,
                'deadlineLabel' => $this->deadlineLabel,
                'totals' => $this->totals,
                'clubEmail' => $this->clubEmail,
                'teacherSpaceUrl' => $this->teacherSpaceUrl,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $binary = $this->fileBinary;

        return [
            Attachment::fromData(fn () => $binary, $this->fileName)
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
