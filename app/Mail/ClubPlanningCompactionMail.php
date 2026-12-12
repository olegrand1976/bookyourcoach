<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Proposition de planning : changements de moniteur à heure égale qui réduisent le coût des moniteurs.
 * Envoyé la première fois (la veille à partir de 18:00), puis à chaque changement de la proposition jusqu'au premier
 * cours du jour. Rien n'est modifié tant qu'un responsable n'a pas validé un changement sur la page de la proposition.
 */
class ClubPlanningCompactionMail extends Mailable
{
    use Queueable, SerializesModels;

    public const KIND_FIRST = 'first';

    public const KIND_UPDATE = 'update';

    public const KIND_WITHDRAWN = 'withdrawn';

    /**
     * @param  list<array{id: int, saving: float, rows: list<array<string, mixed>>}>  $groups
     * @param  list<array<string, mixed>>  $teachers  PlanningCompactionService::describeTeachers()
     */
    public function __construct(
        public string $kind,
        public string $clubName,
        public string $targetDateLabel,
        public array $groups,
        public array $teachers,
        public float $revenueAmount,
        public float $currentCost,
        public float $proposedCost,
        public int $currentWaitMinutes,
        public int $proposedWaitMinutes,
        public string $firstLessonLabel,
        public bool $remindersSent,
        public ?string $pageUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        $saving = number_format($this->currentCost - $this->proposedCost, 2, ',', ' ');
        $subject = match ($this->kind) {
            self::KIND_WITHDRAWN => sprintf('[BookYourCoach] Planning du %s : plus de changement proposé — %s',
                $this->targetDateLabel, $this->clubName),
            self::KIND_UPDATE => sprintf('[BookYourCoach] Mise à jour — planning du %s : %s € d’économie possible — %s',
                $this->targetDateLabel, $saving, $this->clubName),
            default => sprintf('[BookYourCoach] Planning du %s : %s € d’économie possible sur les moniteurs — %s',
                $this->targetDateLabel, $saving, $this->clubName),
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        // Les propriétés publiques ci-dessus sont transmises telles quelles à la vue (Mailable::buildViewData).
        return new Content(view: 'emails.club-planning-compaction');
    }
}
