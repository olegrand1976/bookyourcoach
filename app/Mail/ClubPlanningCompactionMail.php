<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Proposition de planning de la veille : échanges de moniteurs à heure égale qui réduisent l'attente payée.
 * Rien n'est modifié tant qu'un responsable n'a pas cliqué sur « Appliquer » dans le planning.
 */
class ClubPlanningCompactionMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array<string, mixed>>  $rows  PlanningCompactionService::describe()
     */
    public function __construct(
        public string $clubName,
        public string $targetDateLabel,
        public array $rows,
        public float $currentAmount,
        public float $proposedAmount,
        public int $currentMinutes,
        public int $proposedMinutes,
        public string $deadlineLabel,
        public ?string $planningUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        $gain = number_format($this->currentAmount - $this->proposedAmount, 2, ',', ' ');

        return new Envelope(
            subject: sprintf('[BookYourCoach] Planning du %s — %s € d’attente en moins proposés — %s',
                $this->targetDateLabel, $gain, $this->clubName),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.club-planning-compaction',
            with: [
                'clubName' => $this->clubName,
                'targetDateLabel' => $this->targetDateLabel,
                'rows' => $this->rows,
                'currentAmount' => $this->currentAmount,
                'proposedAmount' => $this->proposedAmount,
                'currentMinutes' => $this->currentMinutes,
                'proposedMinutes' => $this->proposedMinutes,
                'deadlineLabel' => $this->deadlineLabel,
                'planningUrl' => $this->planningUrl,
            ],
        );
    }
}
