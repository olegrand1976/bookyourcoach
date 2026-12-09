<?php

namespace App\Console\Commands;

use App\Models\ClubMailbox;
use App\Services\Mailbox\MailboxNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Récapitulatif quotidien des nouveaux e-mails de la boîte commune, pour les responsables
 * qui l'ont choisi (réglage « récapitulatif quotidien »). Une fois par jour au plus par
 * responsable (anti-doublon) ; expéditeur et sujet seulement, jamais le contenu.
 * Planifié en production par Cloud Scheduler (infra/gcp/setup-scheduler-jobs.sh).
 */
class SendClubMailboxDigestCommand extends Command
{
    protected $signature = 'mailbox:notify-digest {--club= : Ne traiter que ce club (identifiant)}';

    protected $description = 'Envoie le récapitulatif quotidien des nouveaux e-mails des boîtes communes des clubs';

    public function handle(MailboxNotifier $notifier): int
    {
        $query = ClubMailbox::query()->orderBy('id');
        if ($this->option('club') !== null) {
            $query->where('club_id', (int) $this->option('club'));
        }

        $total = 0;
        foreach ($query->get() as $mailbox) {
            $sent = $notifier->sendDailyDigests($mailbox);
            $total += $sent;
            $this->info("club {$mailbox->club_id}, boîte {$mailbox->id} : {$sent} récapitulatif(s) envoyé(s).");
            Log::info('Récapitulatif de la boîte e-mail du club', ['club_id' => $mailbox->club_id, 'club_mailbox_id' => $mailbox->id, 'sent' => $sent]);
        }

        $this->info("{$total} récapitulatif(s) envoyé(s) au total.");

        return self::SUCCESS;
    }
}
