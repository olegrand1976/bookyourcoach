<?php

namespace App\Console\Commands;

use App\Models\ClubMailbox;
use App\Services\Mailbox\MailboxSyncReport;
use App\Services\Mailbox\MailboxSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Un passage de synchro entrante des boîtes e-mail communes des clubs (INBOX).
 *
 * Idempotent (curseur UID + UIDVALIDITY, clé unique) et protégé par un verrou par
 * boîte : un passage qui chevauche le précédent saute la boîte concernée.
 * Planifié en production par Cloud Scheduler (infra/gcp/setup-scheduler-jobs.sh).
 */
class SyncClubMailboxesCommand extends Command
{
    protected $signature = 'mailbox:sync
        {--club= : Ne synchroniser que la boîte de ce club (identifiant)}
        {--dry-run : Se connecter et compter, sans rien écrire}';

    protected $description = 'Copie les nouveaux e-mails des boîtes communes des clubs (messagerie miroir, lecture)';

    public function handle(MailboxSyncService $sync): int
    {
        $query = ClubMailbox::query()->orderBy('id');
        if ($this->option('club') !== null) {
            $query->where('club_id', (int) $this->option('club'));
        }

        $dryRun = (bool) $this->option('dry-run');
        $mailboxes = $query->get();
        if ($mailboxes->isEmpty()) {
            $this->info('Aucune boîte connectée.');

            return self::SUCCESS;
        }

        $failures = 0;
        foreach ($mailboxes as $mailbox) {
            $report = $sync->sync($mailbox, $dryRun);
            $prefix = ($dryRun ? '[simulation] ' : '')."club {$mailbox->club_id}, boîte {$mailbox->id} : ";

            match ($report->outcome) {
                MailboxSyncReport::LOCKED => $this->warn($prefix.'passage précédent encore en cours, boîte sautée.'),
                MailboxSyncReport::ERROR => $this->error($prefix.$report->error),
                default => $this->info($prefix.sprintf(
                    '%d e-mail(s) %s, %d restant(s), %d retiré(s) (plus dans la boîte), %d purgé(s) (conservation)%s.',
                    $report->fetched,
                    $dryRun ? 'à copier' : 'copié(s)',
                    $report->pending,
                    $report->removed,
                    $report->purged,
                    $report->uidValidityChanged ? ', UIDVALIDITY changé : copie refaite' : '',
                )),
            };

            if ($report->outcome === MailboxSyncReport::ERROR) {
                $failures++;
            }

            Log::info('Synchro boîte e-mail du club', ['club_id' => $mailbox->club_id, 'club_mailbox_id' => $mailbox->id] + $report->toArray());
        }

        // Une boîte en erreur (mot de passe changé…) est visible du club : le job reste vert
        // tant qu'au moins une boîte passe, pour ne pas alerter sur un problème côté club.
        return $failures === $mailboxes->count() ? self::FAILURE : self::SUCCESS;
    }
}
