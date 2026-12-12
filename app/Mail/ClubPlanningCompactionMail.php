<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Proposition de planning : changements de moniteur à heure égale qui réduisent l'attente payée entre les cours.
 * Récapitulatif chaque soir à partir de 18:00 pour le lendemain (KIND_NONE s'il n'y a rien à proposer), puis à chaque
 * changement de la proposition jusqu'au premier cours du jour. Rien n'est modifié tant qu'un responsable n'a pas
 * validé un changement sur la page de la proposition.
 */
class ClubPlanningCompactionMail extends Mailable
{
    use Queueable, SerializesModels;

    public const KIND_FIRST = 'first';

    public const KIND_UPDATE = 'update';

    public const KIND_WITHDRAWN = 'withdrawn';

    /** Récapitulatif du soir sans changement à proposer. */
    public const KIND_NONE = 'none';

    /**
     * @param  list<array{id: int, minutes: int, saving: float, rows: list<array<string, mixed>>}>  $groups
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
        public int $lessonsCount = 0,
        public bool $tooComplex = false,
    ) {}

    public function envelope(): Envelope
    {
        $minutes = self::duration(max(0, $this->currentWaitMinutes - $this->proposedWaitMinutes));
        $subject = match ($this->kind) {
            self::KIND_NONE => sprintf('[BookYourCoach] Planning du %s : aucun changement à proposer — %s',
                $this->targetDateLabel, $this->clubName),
            self::KIND_WITHDRAWN => sprintf('[BookYourCoach] Planning du %s : plus de changement proposé — %s',
                $this->targetDateLabel, $this->clubName),
            self::KIND_UPDATE => sprintf('[BookYourCoach] Mise à jour — planning du %s : %s d’attente payée en moins — %s',
                $this->targetDateLabel, $minutes, $this->clubName),
            default => sprintf('[BookYourCoach] Planning du %s : %s d’attente payée en moins — %s',
                $this->targetDateLabel, $minutes, $this->clubName),
        };

        return new Envelope(subject: $subject);
    }

    public static function duration(int $minutes): string
    {
        return $minutes >= 60 ? intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) : $minutes.' min';
    }

    public function content(): Content
    {
        // Les propriétés publiques ci-dessus sont transmises telles quelles à la vue (Mailable::buildViewData).
        return new Content(view: 'emails.club-planning-compaction');
    }
}
