<?php

namespace Tests\Feature\Mailbox;

use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\User;
use App\Services\Mailbox\ImapAttachmentInfo;
use App\Services\Mailbox\ImapCredentials;
use App\Services\Mailbox\ImapGateway;
use App\Services\Mailbox\MailboxSyncReport;
use App\Services\Mailbox\MailboxSyncService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeImapGateway;
use Tests\TestCase;

/**
 * Messagerie miroir, lot 1 : boîte e-mail commune du club en lecture (serveur IMAP simulé).
 */
class ClubMailboxTest extends TestCase
{
    private const MAILBOX_PASSWORD = 'MotDePasseDeLaBoite-9f3!';

    private const CONFIRMED = ['confirmation_method' => 'password', 'password' => 'password'];

    private FakeImapGateway $imap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->imap = new FakeImapGateway;
        $this->app->instance(ImapGateway::class, $this->imap);
    }

    private function connectPayload(array $overrides = []): array
    {
        return array_merge(self::CONFIRMED, [
            'email_address' => 'info@example.test',
            'imap_host' => 'ssl0.ovh.net',
            'imap_port' => 993,
            'mailbox_password' => self::MAILBOX_PASSWORD,
        ], $overrides);
    }

    private function mailboxFor(int $clubId): ClubMailbox
    {
        return ClubMailbox::create([
            'club_id' => $clubId,
            'email_address' => 'info@example.test',
            'imap_host' => 'ssl0.ovh.net',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'username' => 'info@example.test',
            'password' => self::MAILBOX_PASSWORD,
            'status' => ClubMailbox::STATUS_NEVER_SYNCED,
            'last_uid' => 0,
            'sync_since' => now()->subDays(30),
        ]);
    }

    private function sync(ClubMailbox $mailbox, bool $dryRun = false): MailboxSyncReport
    {
        return app(MailboxSyncService::class)->sync($mailbox->fresh(), $dryRun);
    }

    private function clubUserWithRole(string $role, bool $isAdmin): User
    {
        $user = User::factory()->create(['role' => 'club', 'status' => 'active', 'is_active' => true]);
        $club = Club::factory()->create();
        DB::table('club_user')->insert([
            'user_id' => $user->id, 'club_id' => $club->id, 'role' => $role, 'is_admin' => $isAdmin,
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user->club_id = $club->id;

        return $user;
    }

    // ------------------------------------------------------------------
    // Connexion : mot de passe chiffré, jamais exposé, confirmation forte
    // ------------------------------------------------------------------

    #[Test]
    public function connecting_stores_the_password_encrypted_and_never_returns_it(): void
    {
        $user = $this->actingAsClub();
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        $response = $this->postJson('/api/club/mailbox', $this->connectPayload())
            ->assertOk()
            ->assertJsonPath('data.mailbox.status', ClubMailbox::STATUS_NEVER_SYNCED)
            ->assertJsonPath('data.mailbox.email_address', 'info@example.test')
            ->assertJsonPath('data.mailbox.username', 'info@example.test');

        $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, $response->getContent());
        $this->assertArrayNotHasKey('password', $response->json('data.mailbox'));

        $raw = DB::table('club_mailboxes')->where('club_id', $user->club_id)->value('password');
        $this->assertNotSame(self::MAILBOX_PASSWORD, $raw);
        $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, (string) $raw);
        $this->assertSame(self::MAILBOX_PASSWORD, Crypt::decryptString($raw));

        // Le test de connexion a bien utilisé le mot de passe saisi.
        $this->assertSame(self::MAILBOX_PASSWORD, $this->imap->opened[0]->password());

        $shown = $this->getJson('/api/club/mailbox')->assertOk();
        $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, $shown->getContent());
        $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, json_encode(ClubMailbox::first()->toArray()));

        foreach ($logged as $line) {
            $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, $line);
        }
    }

    #[Test]
    public function credentials_never_show_the_password_when_dumped_or_serialized(): void
    {
        $credentials = new ImapCredentials('ssl0.ovh.net', 993, 'ssl', 'info@example.test', self::MAILBOX_PASSWORD);

        $this->assertStringNotContainsString(self::MAILBOX_PASSWORD, print_r($credentials, true));
        $this->expectException(\LogicException::class);
        serialize($credentials);
    }

    #[Test]
    public function a_refused_mailbox_password_saves_nothing_and_explains_why(): void
    {
        $user = $this->actingAsClub();
        $this->imap->expectedPassword = 'autre-mot-de-passe';

        $this->postJson('/api/club/mailbox', $this->connectPayload())
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'MAILBOX_CONNECTION_FAILED')
            ->assertJsonPath('message', 'Identifiant ou mot de passe refusé par le serveur de la boîte.');

        $this->assertDatabaseMissing('club_mailboxes', ['club_id' => $user->club_id]);
    }

    #[Test]
    public function an_unreachable_server_saves_nothing(): void
    {
        $user = $this->actingAsClub();
        $this->imap->unreachable = true;

        $this->postJson('/api/club/mailbox', $this->connectPayload())
            ->assertStatus(422)
            ->assertJsonPath('data.kind', 'unreachable');

        $this->assertDatabaseMissing('club_mailboxes', ['club_id' => $user->club_id]);
    }

    #[Test]
    public function connecting_requires_the_account_password_or_a_two_factor_code(): void
    {
        $user = $this->actingAsClub();

        $this->postJson('/api/club/mailbox', array_merge($this->connectPayload(), ['confirmation_method' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation_method']);

        $this->postJson('/api/club/mailbox', $this->connectPayload(['password' => 'mauvais']))
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'MAILBOX_CONFIRMATION_INVALID');

        $this->assertDatabaseMissing('club_mailboxes', ['club_id' => $user->club_id]);
        $this->assertSame([], $this->imap->opened, 'Aucune connexion à la boîte sans confirmation.');

        $code = app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($user->two_factor_secret);
        $this->postJson('/api/club/mailbox', $this->connectPayload(['confirmation_method' => 'totp', 'password' => null, 'code' => $code]))
            ->assertOk();
    }

    #[Test]
    public function only_known_imap_servers_and_ports_are_accepted(): void
    {
        $this->actingAsClub();

        $this->postJson('/api/club/mailbox', $this->connectPayload(['imap_host' => '169.254.169.254']))
            ->assertStatus(422)->assertJsonValidationErrors(['imap_host']);
        $this->postJson('/api/club/mailbox', $this->connectPayload(['imap_port' => 22]))
            ->assertStatus(422)->assertJsonValidationErrors(['imap_port']);

        $this->assertSame([], $this->imap->opened);
    }

    // ------------------------------------------------------------------
    // Synchro entrante incrémentale
    // ------------------------------------------------------------------

    #[Test]
    public function sync_is_incremental_and_idempotent(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);
        $this->imap->deliver(2, seen: true);
        $this->imap->deliver(3);
        // Trop ancien pour la première copie (30 jours).
        $this->imap->deliver(4, date: now()->subDays(45));
        ksort($this->imap->messages);

        $report = $this->sync($mailbox);
        $this->assertSame(MailboxSyncReport::OK, $report->outcome);
        $this->assertSame(3, $report->fetched);
        $this->assertSame(3, ClubMailboxMessage::count());

        $mailbox->refresh();
        $this->assertSame(ClubMailbox::STATUS_CONNECTED, $mailbox->status);
        $this->assertSame(1000, $mailbox->uid_validity);
        $this->assertSame(3, $mailbox->last_uid);
        $this->assertNotNull($mailbox->last_synced_at);
        // État « lu » initial : celui de la boîte.
        $this->assertNotNull(ClubMailboxMessage::where('uid', 2)->value('read_at'));
        $this->assertNull(ClubMailboxMessage::where('uid', 1)->value('read_at'));

        // Deuxième passage sans nouveau message : rien n'est relu ni dupliqué.
        $this->imap->fetchedUids = [];
        $report = $this->sync($mailbox);
        $this->assertSame(0, $report->fetched);
        $this->assertSame([], $this->imap->fetchedUids);
        $this->assertSame(3, ClubMailboxMessage::count());

        // Nouveau message : seul lui est lu.
        $this->imap->deliver(5, subject: 'Nouveau');
        $report = $this->sync($mailbox);
        $this->assertSame(1, $report->fetched);
        $this->assertSame([5], $this->imap->fetchedUids);
        $this->assertSame(4, ClubMailboxMessage::count());
        $this->assertSame(5, $mailbox->fresh()->last_uid);
    }

    #[Test]
    public function an_interrupted_pass_resumes_without_duplicates(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        config(['bookyourcoach.mailbox.max_messages_per_pass' => 2]);
        foreach ([1, 2, 3, 4, 5] as $uid) {
            $this->imap->deliver($uid);
        }

        $report = $this->sync($mailbox);
        $this->assertSame(2, $report->fetched);
        $this->assertSame(3, $report->pending);

        // Curseur remis en arrière (passage interrompu avant sa mise à jour) : pas de doublon.
        $mailbox->forceFill(['last_uid' => 0])->save();
        $this->sync($mailbox);
        $this->sync($mailbox);
        $this->sync($mailbox);

        $this->assertSame(5, ClubMailboxMessage::count());
        $this->assertSame(5, ClubMailboxMessage::distinct()->count('uid'));
    }

    #[Test]
    public function a_new_uidvalidity_rebuilds_the_copy_and_keeps_the_local_read_state(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(10, messageId: '<a@example.test>');
        $this->imap->deliver(11, messageId: '<b@example.test>');
        $this->sync($mailbox);
        ClubMailboxMessage::where('uid', 10)->update(['read_at' => now()]);

        // Le serveur renumérote la boîte.
        $this->imap->uidValidity = 2000;
        $this->imap->messages = [];
        $this->imap->deliver(1, messageId: '<a@example.test>');
        $this->imap->deliver(2, messageId: '<b@example.test>');

        $report = $this->sync($mailbox);

        $this->assertTrue($report->uidValidityChanged);
        $this->assertSame(2, ClubMailboxMessage::count());
        $this->assertSame(0, ClubMailboxMessage::where('uid_validity', 1000)->count());
        $this->assertSame(2000, $mailbox->fresh()->uid_validity);
        $this->assertSame(2, $mailbox->fresh()->last_uid);
        $this->assertNotNull(ClubMailboxMessage::where('message_id', '<a@example.test>')->value('read_at'));
        $this->assertNull(ClubMailboxMessage::where('message_id', '<b@example.test>')->value('read_at'));
    }

    #[Test]
    public function messages_removed_from_the_inbox_leave_the_copy_and_old_ones_are_purged(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);
        $this->imap->deliver(2);
        $this->imap->deliver(3);
        $this->sync($mailbox);

        unset($this->imap->messages[2]);
        ClubMailboxMessage::where('uid', 3)->update(['received_at' => now()->subDays(120)]);

        $report = $this->sync($mailbox);

        $this->assertSame(1, $report->removed);
        $this->assertSame(1, $report->purged);
        $this->assertSame([1], ClubMailboxMessage::pluck('uid')->all());
    }

    #[Test]
    public function the_command_dry_run_writes_nothing(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);
        $this->imap->deliver(2);

        $this->artisan('mailbox:sync', ['--dry-run' => true])
            ->expectsOutputToContain('2 e-mail(s) à copier')
            ->assertSuccessful();

        $this->assertSame(0, ClubMailboxMessage::count());
        $mailbox->refresh();
        $this->assertNull($mailbox->uid_validity);
        $this->assertSame(ClubMailbox::STATUS_NEVER_SYNCED, $mailbox->status);
        $this->assertSame(0, $this->imap->fetchCalls);

        $this->artisan('mailbox:sync')->assertSuccessful();
        $this->assertSame(2, ClubMailboxMessage::count());
    }

    #[Test]
    public function overlapping_passes_are_prevented_by_a_lock(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);

        $lock = Cache::lock(MailboxSyncService::lockKey($mailbox->id), 60);
        $this->assertTrue($lock->get());

        $this->assertSame(MailboxSyncReport::LOCKED, $this->sync($mailbox)->outcome);
        $this->assertSame(0, ClubMailboxMessage::count());

        $lock->release();
        $this->assertSame(MailboxSyncReport::OK, $this->sync($mailbox)->outcome);
    }

    #[Test]
    public function a_failing_mailbox_shows_a_readable_error(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->expectedPassword = 'change-par-le-club';

        $report = $this->sync($mailbox);

        $this->assertSame(MailboxSyncReport::ERROR, $report->outcome);
        $mailbox->refresh();
        $this->assertSame(ClubMailbox::STATUS_ERROR, $mailbox->status);
        $this->assertSame('Identifiant ou mot de passe refusé par le serveur de la boîte.', $mailbox->last_error);

        $this->getJson('/api/club/mailbox')
            ->assertOk()
            ->assertJsonPath('data.mailbox.status_label', 'Erreur')
            ->assertJsonPath('data.mailbox.last_error', 'Identifiant ou mot de passe refusé par le serveur de la boîte.');
    }

    // ------------------------------------------------------------------
    // Lecture sûre
    // ------------------------------------------------------------------

    #[Test]
    public function html_is_sanitized_and_remote_images_are_flagged(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1, html: '<div onclick="steal()" onmouseover="x()">Bonjour<script>alert(1)</script>'
            .'<a href="javascript:alert(2)">piège</a><a href="https://example.test/ok">lien</a>'
            .'<img src="https://tracker.example.test/pixel.gif" onerror="y()"><img src="cid:logo">'
            .'<iframe src="https://example.test"></iframe><form action="https://example.test"><input name="x"></form>'
            .'<style>body{display:none}</style></div>');
        $this->sync($mailbox);

        $stored = ClubMailboxMessage::firstOrFail()->body_html;
        foreach (['<script', 'alert(1)', 'onclick', 'onmouseover', 'onerror', 'javascript:', '<iframe', '<form', '<input', '<style', 'cid:'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $stored);
        }
        $this->assertStringContainsString('https://example.test/ok', $stored);

        $id = ClubMailboxMessage::firstOrFail()->id;
        $response = $this->getJson("/api/club/mailbox/messages/{$id}")
            ->assertOk()
            ->assertJsonPath('data.has_remote_images', true);
        $this->assertStringNotContainsString('<script', $response->json('data.html'));
        $this->assertStringContainsString('noopener', $response->json('data.html'));
    }

    #[Test]
    public function html_stored_before_a_policy_change_is_sanitized_again_when_read(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $message = ClubMailboxMessage::create([
            'club_id' => $user->club_id, 'club_mailbox_id' => $mailbox->id, 'uid_validity' => 1, 'uid' => 1,
            'subject' => 'Ancien', 'received_at' => now(), 'body_html' => '<p onclick="x()">ok</p><script>alert(1)</script>',
        ]);

        $html = $this->getJson("/api/club/mailbox/messages/{$message->id}")->assertOk()->json('data.html');

        $this->assertSame('<p>ok</p>', $html);
    }

    #[Test]
    public function opening_a_message_marks_it_read_locally_and_the_list_filters_unread(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1, subject: 'Inscription stage');
        $this->imap->deliver(2, subject: 'Question facture', from: 'compta@example.test');
        $this->sync($mailbox);

        $this->getJson('/api/club/mailbox/messages')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonPath('data.messages.0.subject', 'Question facture');

        $this->getJson('/api/club/mailbox/messages?q=compta')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson('/api/club/mailbox/messages?q=stage')->assertOk()->assertJsonPath('data.messages.0.subject', 'Inscription stage');

        $id = ClubMailboxMessage::where('uid', 1)->value('id');
        $this->getJson("/api/club/mailbox/messages/{$id}")->assertOk()->assertJsonPath('data.read', true);

        $this->getJson('/api/club/mailbox/messages?unread=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.unread_count', 1);
        $this->assertSame($user->id, ClubMailboxMessage::find($id)->read_by_user_id);
    }

    #[Test]
    public function attachments_are_downloaded_on_demand_and_never_stored(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1, attachments: [new ImapAttachmentInfo('2', 'certificat médical.pdf', 'application/pdf', 7)]);
        $this->imap->attachmentContents['1:2'] = '%PDF-1.';
        $this->sync($mailbox);

        $message = ClubMailboxMessage::firstOrFail();
        $this->assertStringNotContainsString('%PDF', json_encode($message->getAttributes()));

        $this->getJson("/api/club/mailbox/messages/{$message->id}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.name', 'certificat médical.pdf')
            ->assertJsonPath('data.attachments.0.index', 0);

        $download = $this->get("/api/club/mailbox/messages/{$message->id}/attachments/0");
        $download->assertOk();
        $this->assertSame('%PDF-1.', $download->getContent());
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/octet-stream', $download->headers->get('Content-Type'));

        $this->getJson("/api/club/mailbox/messages/{$message->id}/attachments/5")->assertNotFound();

        // E-mail retiré de la boîte entre-temps : la copie suit.
        unset($this->imap->messages[1]);
        $this->getJson("/api/club/mailbox/messages/{$message->id}/attachments/0")->assertNotFound();
        $this->assertSame(0, ClubMailboxMessage::count());
    }

    // ------------------------------------------------------------------
    // Accès : responsables du club seulement, cloisonnement par club
    // ------------------------------------------------------------------

    #[Test]
    public function another_club_never_sees_the_mailbox_or_its_messages(): void
    {
        $owner = $this->actingAsClub();
        $mailbox = $this->mailboxFor($owner->club_id);
        $this->imap->deliver(1, subject: 'Confidentiel');
        $this->sync($mailbox);
        $id = ClubMailboxMessage::firstOrFail()->id;

        $other = $this->clubUserWithRole('owner', true);
        Sanctum::actingAs($other);

        $this->getJson('/api/club/mailbox')->assertOk()->assertJsonPath('data.mailbox', null);
        $this->getJson('/api/club/mailbox/messages')->assertNotFound();
        $this->getJson("/api/club/mailbox/messages/{$id}")->assertNotFound();
        $this->getJson("/api/club/mailbox/messages/{$id}/attachments/0")->assertNotFound();

        // Même avec sa propre boîte, l'autre club ne lit que la sienne.
        $this->mailboxFor($other->club_id);
        $this->getJson('/api/club/mailbox/messages')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson("/api/club/mailbox/messages/{$id}")->assertNotFound();

        // Et sa déconnexion n'efface pas la copie du premier club.
        $this->postJson('/api/club/mailbox/disconnect', self::CONFIRMED)->assertOk();
        $this->assertSame(1, ClubMailboxMessage::where('club_id', $owner->club_id)->count());
        $this->assertDatabaseHas('club_mailboxes', ['club_id' => $owner->club_id]);
    }

    #[Test]
    public function only_club_administrators_reach_the_mailbox(): void
    {
        $member = $this->clubUserWithRole('member', false);
        $mailbox = $this->mailboxFor($member->club_id);
        Sanctum::actingAs($member);

        $this->getJson('/api/club/mailbox')->assertForbidden();
        $this->getJson('/api/club/mailbox/messages')->assertForbidden();
        $this->postJson('/api/club/mailbox', $this->connectPayload())->assertForbidden();
        $this->postJson('/api/club/mailbox/disconnect', self::CONFIRMED)->assertForbidden();
        $this->assertDatabaseHas('club_mailboxes', ['id' => $mailbox->id]);

        $manager = $this->clubUserWithRole('manager', false);
        Sanctum::actingAs($manager);
        $this->getJson('/api/club/mailbox')->assertOk();

        $this->actingAsTeacher();
        $this->getJson('/api/club/mailbox')->assertForbidden();

        $this->actingAsStudent();
        $this->getJson('/api/club/mailbox/messages')->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Déconnexion : efface la copie
    // ------------------------------------------------------------------

    #[Test]
    public function disconnecting_requires_confirmation_and_erases_the_copy(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);
        $this->imap->deliver(2);
        $this->sync($mailbox);
        $this->assertSame(2, ClubMailboxMessage::count());

        $this->postJson('/api/club/mailbox/disconnect', ['confirmation_method' => 'password', 'password' => 'mauvais'])
            ->assertStatus(422)
            ->assertJsonPath('data.code', 'MAILBOX_CONFIRMATION_INVALID');
        $this->assertSame(2, ClubMailboxMessage::count());

        $this->postJson('/api/club/mailbox/disconnect', self::CONFIRMED)
            ->assertOk()
            ->assertJsonPath('data.messages_deleted', 2);

        $this->assertSame(0, ClubMailboxMessage::count());
        $this->assertDatabaseMissing('club_mailboxes', ['id' => $mailbox->id]);
        $this->getJson('/api/club/mailbox')->assertOk()->assertJsonPath('data.mailbox', null);
    }

    #[Test]
    public function connecting_another_mailbox_erases_the_previous_copy_but_a_new_password_keeps_it(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);
        $this->sync($mailbox);

        // Même boîte, nouveau mot de passe : la copie et le curseur restent.
        $this->postJson('/api/club/mailbox', $this->connectPayload(['mailbox_password' => 'nouveau-secret-1']))->assertOk();
        $this->assertSame(1, ClubMailboxMessage::count());
        $this->assertSame('nouveau-secret-1', ClubMailbox::firstOrFail()->password);
        $this->assertSame(ClubMailbox::STATUS_CONNECTED, ClubMailbox::firstOrFail()->status);

        // Autre adresse : l'ancienne copie est effacée.
        $this->postJson('/api/club/mailbox', $this->connectPayload(['email_address' => 'secretariat@example.test']))->assertOk();
        $this->assertSame(0, ClubMailboxMessage::count());
        $this->assertSame(1, ClubMailbox::count());
        $this->assertSame(ClubMailbox::STATUS_NEVER_SYNCED, ClubMailbox::firstOrFail()->status);
    }

    #[Test]
    public function sync_now_from_the_screen_reports_progress(): void
    {
        $user = $this->actingAsClub();
        $this->mailboxFor($user->club_id);
        $this->imap->deliver(1);

        $this->postJson('/api/club/mailbox/sync')
            ->assertOk()
            ->assertJsonPath('data.report.fetched', 1)
            ->assertJsonPath('data.mailbox.status', ClubMailbox::STATUS_CONNECTED)
            ->assertJsonPath('data.mailbox.unread_count', 1);
    }

    #[Test]
    public function received_dates_from_other_time_zones_are_stored_in_the_app_time_zone(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->mailboxFor($user->club_id);
        $sent = Carbon::parse('2026-12-08 10:00:00', 'America/New_York');
        Carbon::setTestNow('2026-12-09 12:00:00');
        $this->imap->deliver(1, date: $sent);

        $this->sync($mailbox);

        $this->assertTrue(ClubMailboxMessage::firstOrFail()->received_at->equalTo($sent));
        Carbon::setTestNow();
    }
}
