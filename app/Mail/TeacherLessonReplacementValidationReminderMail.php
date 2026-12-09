<?php

namespace App\Mail;

use App\Models\Club;
use App\Models\Teacher;
use App\Services\LessonReplacementValidationReminderService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * Relance après le cours : demande(s) de remplacement sans réponse définitive, à valider pour la paie.
 * Envoyée à un enseignant de l'échange (demandeur ou remplaçant) ; responsables du club en copie à la
 * dernière relance. Aucune donnée d'élève.
 */
class TeacherLessonReplacementValidationReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, array{replacement: \App\Models\LessonReplacement, role: string, final: bool}>  $items
     * @param  list<string>  $ccEmails
     */
    public function __construct(
        public Club $club,
        public Teacher $teacher,
        public Collection $items,
        public bool $isFinal,
        public array $ccEmails = [],
        public string $teacherDashboardUrl = '',
    ) {}

    public function envelope(): Envelope
    {
        $cc = [];
        foreach ($this->ccEmails as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $cc[] = new Address($email);
            }
        }

        $subject = $this->isFinal
            ? "[{$this->club->name}] Dernier rappel — remplacement à valider pour votre paie"
            : "[{$this->club->name}] Remplacement à valider — sans réponse, votre paie sera ralentie";

        return new Envelope(subject: $subject, cc: $cc);
    }

    public function content(): Content
    {
        $rows = $this->items->map(function (array $item) {
            $replacement = $item['replacement'];
            $lesson = $replacement->lesson;
            $isSubstitute = $item['role'] === LessonReplacementValidationReminderService::ROLE_SUBSTITUTE;
            $otherName = $isSubstitute
                ? ($replacement->originalTeacher?->user?->name ?? 'un collègue')
                : ($replacement->replacementTeacher?->user?->name ?? 'votre collègue');

            return [
                'when' => $lesson->start_time->format('d/m/Y H:i').($lesson->end_time ? ' – '.$lesson->end_time->format('H:i') : ''),
                'type' => $lesson->courseType?->name ?? '—',
                'exchange' => $isSubstitute
                    ? "{$otherName} vous a demandé de le ou la remplacer"
                    : "Vous avez demandé à {$otherName} de vous remplacer",
                'action' => $isSubstitute
                    ? 'Acceptez si vous avez donné ce cours, sinon refusez.'
                    : "Si {$otherName} a donné le cours, demandez-lui de l’accepter ; si vous l’avez donné vous-même, supprimez la demande.",
            ];
        })->all();

        return new Content(
            view: 'emails.teacher-lesson-replacement-validation-reminder',
            with: [
                'clubName' => $this->club->name,
                'teacherName' => $this->teacher->user?->name,
                'rows' => $rows,
                'isFinal' => $this->isFinal,
                'teacherDashboardUrl' => $this->teacherDashboardUrl,
            ],
        );
    }
}
