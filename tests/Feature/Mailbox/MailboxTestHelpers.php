<?php

namespace Tests\Feature\Mailbox;

use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\User;
use App\Services\Mailbox\ImapGateway;
use App\Services\Mailbox\MailboxSyncReport;
use App\Services\Mailbox\MailboxSyncService;
use App\Services\Mailbox\SmtpGateway;
use Illuminate\Support\Facades\DB;
use Tests\Fakes\FakeImapGateway;
use Tests\Fakes\FakeSmtpGateway;

/**
 * Outils communs aux tests de la messagerie miroir (serveurs IMAP et SMTP simulés).
 * Données fictives seulement.
 */
trait MailboxTestHelpers
{
    protected FakeImapGateway $imap;

    protected FakeSmtpGateway $smtp;

    protected function fakeMailServers(): void
    {
        $this->imap = new FakeImapGateway;
        $this->smtp = new FakeSmtpGateway;
        $this->app->instance(ImapGateway::class, $this->imap);
        $this->app->instance(SmtpGateway::class, $this->smtp);
    }

    protected function mailboxFor(int $clubId, string $host = 'ssl0.ovh.net', array $extra = []): ClubMailbox
    {
        return ClubMailbox::create(array_merge([
            'club_id' => $clubId,
            'email_address' => 'info@example.test',
            'imap_host' => $host,
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'username' => 'info@example.test',
            'password' => self::MAILBOX_SECRET,
            'status' => ClubMailbox::STATUS_CONNECTED,
            'last_uid' => 0,
            'sync_since' => now()->subDays(30),
            'connected_at' => now()->subDays(2),
        ], $extra));
    }

    protected function syncMailbox(ClubMailbox $mailbox): MailboxSyncReport
    {
        return app(MailboxSyncService::class)->sync($mailbox->fresh());
    }

    /** Boîte connectée et déjà synchronisée une fois (UIDVALIDITY connu). */
    protected function syncedMailbox(int $clubId, string $host = 'ssl0.ovh.net'): ClubMailbox
    {
        $mailbox = $this->mailboxFor($clubId, $host);
        $this->syncMailbox($mailbox);

        return $mailbox->fresh();
    }

    protected function copiedMessage(ClubMailbox $mailbox, int $uid): ClubMailboxMessage
    {
        return ClubMailboxMessage::query()->where('club_mailbox_id', $mailbox->id)->where('uid', $uid)->firstOrFail();
    }

    /** Responsable supplémentaire du même club. */
    protected function addManager(int $clubId, string $role = 'manager', array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['role' => 'club', 'status' => 'active', 'is_active' => true], $attributes));
        DB::table('club_user')->insert([
            'user_id' => $user->id, 'club_id' => $clubId, 'role' => $role, 'is_admin' => false,
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    /** Responsable d'un autre club (cloisonnement). */
    protected function otherClubManager(): User
    {
        $club = Club::factory()->create();

        return $this->addManager($club->id, 'owner');
    }
}
