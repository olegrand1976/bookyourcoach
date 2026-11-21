<?php

namespace App\Notifications;

use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient un compte élève qu'un élève lui a été associé par le club (même compte, comptes fusionnés
 * ou lien famille) : il voit désormais ses cours et abonnements depuis sa connexion.
 */
class StudentHouseholdLinkedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $clubName,
        public readonly string $linkedStudentName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $firstName = trim((string) ($notifiable->first_name ?? '')) ?: trim((string) ($notifiable->name ?? ''));

        return (new MailMessage)
            ->subject("Élève associé à votre compte — {$this->clubName}")
            ->greeting($firstName !== '' ? "Bonjour {$firstName}," : 'Bonjour,')
            ->line("Le club **{$this->clubName}** a associé **{$this->linkedStudentName}** à votre compte Activibe.")
            ->line('Depuis votre connexion, vous voyez désormais ses cours et ses abonnements.')
            ->action('Accéder à mon espace', FrontendUrl::login('/student/dashboard'))
            ->line('Si cette association n’est pas correcte, contactez le club.')
            ->salutation('L’équipe Activibe');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'club_name' => $this->clubName,
            'linked_student_name' => $this->linkedStudentName,
        ];
    }
}
