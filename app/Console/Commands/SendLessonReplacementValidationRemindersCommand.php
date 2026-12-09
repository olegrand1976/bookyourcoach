<?php

namespace App\Console\Commands;

use App\Services\LessonReplacementValidationReminderService;
use Illuminate\Console\Command;

/**
 * Cours passés dont la demande de remplacement est toujours en attente : relance des deux enseignants
 * de l'échange (J+1, J+3, J+7 ; responsables du club en copie à la dernière). Une fois par jour.
 */
class SendLessonReplacementValidationRemindersCommand extends Command
{
    protected $signature = 'lesson-replacements:send-validation-reminders
        {--dry-run : Compte les relances dues sans rien envoyer ni enregistrer}';

    protected $description = 'Relance les enseignants dont un remplacement (cours passé) attend une réponse définitive (paie)';

    public function handle(LessonReplacementValidationReminderService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $stats = $service->run($dryRun);

        $this->info(sprintf(
            '%sDemandes à relancer : %d (dont dernière relance : %d) — e-mails : %d, sans adresse : %d, erreurs : %d',
            $dryRun ? '[dry-run] ' : '',
            $stats['replacements'],
            $stats['final'],
            $stats['emails'],
            $stats['skipped_no_email'],
            $stats['errors'],
        ));

        return self::SUCCESS;
    }
}
