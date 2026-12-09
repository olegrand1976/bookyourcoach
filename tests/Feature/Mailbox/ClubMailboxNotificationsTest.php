<?php

namespace Tests\Feature\Mailbox;

use App\Mail\ClubMailboxNewMessagesMail;
use App\Models\ClubMailboxNotificationSetting;
use App\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Notifications des nouveaux e-mails : pastille (compteurs), cloche (anti-doublon),
 * e-mail selon le réglage de chaque responsable (jamais par défaut, immédiat regroupé,
 * récapitulatif quotidien), sans contenu d'e-mail.
 */
class ClubMailboxNotificationsTest extends TestCase
{
    use MailboxTestHelpers;

    private const MAILBOX_SECRET = 'SecretBoiteDeTest-93!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMailServers();
        Mail::fake();
    }

    private function bell(int $userId): ?Notification
    {
        return Notification::query()->where('user_id', $userId)->where('type', 'mailbox_new_messages')->first();
    }

    #[Test]
    public function the_first_copy_notifies_nobody_then_new_mail_rings_the_bell_once(): void
    {
        $user = $this->actingAsClub();
        $colleague = $this->addManager($user->club_id);
        $member = $this->addManager($user->club_id, 'member');
        $this->imap->deliver(1, subject: 'Ancien');
        $mailbox = $this->syncedMailbox($user->club_id);
        $this->assertSame(0, Notification::query()->count(), 'la copie initiale n\'est pas « nouvelle »');

        $this->imap->deliver(2, subject: 'Inscription confidentielle');
        $this->imap->deliver(3, subject: 'Autre', seen: true);
        $this->syncMailbox($mailbox);

        $bell = $this->bell($user->id);
        $this->assertNotNull($bell);
        $this->assertSame(1, $bell->data['count'], 'un e-mail déjà lu dans la boîte ne sonne pas');
        $this->assertSame('/club/mailbox', $bell->data['url']);
        $this->assertStringNotContainsString('Inscription confidentielle', $bell->title.$bell->message.json_encode($bell->data));
        $this->assertNotNull($this->bell($colleague->id));
        $this->assertNull($this->bell($member->id), 'un simple membre ne voit pas la boîte');

        // Anti-doublon : la notification non lue est mise à jour, pas dupliquée.
        $this->imap->deliver(4);
        $this->syncMailbox($mailbox);
        $this->assertSame(1, Notification::query()->where('user_id', $user->id)->count());
        $this->assertSame(2, $this->bell($user->id)->data['count']);

        // Lue : la suivante en crée une nouvelle.
        $this->postJson("/api/club/notifications/{$bell->id}/read")->assertOk();
        $this->imap->deliver(5);
        $this->syncMailbox($mailbox);
        $this->assertSame(2, Notification::query()->where('user_id', $user->id)->count());

        // Un passage sans nouveauté ne sonne pas.
        $this->syncMailbox($mailbox);
        $this->assertSame(2, Notification::query()->where('user_id', $user->id)->count());

        Mail::assertNothingSent();
    }

    #[Test]
    public function the_badge_counters_are_updated_by_the_sync(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->syncedMailbox($user->club_id);
        $this->getJson('/api/club/mailbox/counters')->assertOk()
            ->assertJsonPath('data.connected', true)
            ->assertJsonPath('data.counters.unread', 0);

        $this->imap->deliver(1);
        $this->imap->deliver(2);
        $this->syncMailbox($mailbox);

        $this->getJson('/api/club/mailbox/counters')->assertOk()
            ->assertJsonPath('data.counters.unread', 2)
            ->assertJsonPath('data.counters.open', 2);
    }

    #[Test]
    public function by_default_no_email_is_sent_and_the_bell_can_be_turned_off(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->syncedMailbox($user->club_id);

        $this->getJson('/api/club/mailbox/notification-settings')->assertOk()
            ->assertJsonPath('data.in_app', true)
            ->assertJsonPath('data.email_frequency', 'never');

        $this->putJson('/api/club/mailbox/notification-settings', ['in_app' => false, 'email_frequency' => 'never'])->assertOk();
        $this->imap->deliver(1);
        $this->syncMailbox($mailbox);

        $this->assertNull($this->bell($user->id));
        Mail::assertNothingSent();

        $this->putJson('/api/club/mailbox/notification-settings', ['in_app' => true, 'email_frequency' => 'hourly'])
            ->assertStatus(422);
    }

    #[Test]
    public function immediate_emails_are_grouped_and_never_repeat_a_message(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->syncedMailbox($user->club_id);
        $this->imap->deliver(1, subject: 'Déjà là avant le réglage');
        $this->syncMailbox($mailbox);

        $this->putJson('/api/club/mailbox/notification-settings', ['in_app' => true, 'email_frequency' => 'immediate'])->assertOk();

        $this->imap->deliver(2, subject: 'Stage de printemps', from: 'parent@example.test');
        $this->imap->deliver(3, subject: 'Certificat médical');
        $this->syncMailbox($mailbox);

        Mail::assertSent(ClubMailboxNewMessagesMail::class, 1);
        Mail::assertSent(ClubMailboxNewMessagesMail::class, function (ClubMailboxNewMessagesMail $mail) use ($user) {
            $subjects = array_column($mail->lines, 'subject');
            $html = $mail->render();

            return $mail->hasTo($user->email)
                && $mail->kind === ClubMailboxNewMessagesMail::IMMEDIATE
                && $mail->total === 2
                && $subjects === ['Stage de printemps', 'Certificat médical']
                && ! str_contains($html, 'Bonjour') // corps des e-mails jamais recopié
                && str_contains($html, '/club/mailbox');
        });

        // Dans l'intervalle : regroupé au passage suivant, rien de plus maintenant.
        $this->imap->deliver(4, subject: 'Quatrième');
        $this->syncMailbox($mailbox);
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 1);

        // Après l'intervalle, même sans nouvel e-mail : celui en attente part, seul.
        Carbon::setTestNow(now()->addMinutes(16));
        try {
            $this->syncMailbox($mailbox);
        } finally {
            Carbon::setTestNow();
        }
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 2);
        Mail::assertSent(ClubMailboxNewMessagesMail::class, fn (ClubMailboxNewMessagesMail $m) => array_column($m->lines, 'subject') === ['Quatrième']);

        // Plus rien de neuf : plus d'e-mail.
        Carbon::setTestNow(now()->addMinutes(40));
        try {
            $this->syncMailbox($mailbox);
        } finally {
            Carbon::setTestNow();
        }
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 2);
    }

    #[Test]
    public function the_daily_digest_is_sent_once_a_day_to_those_who_chose_it(): void
    {
        $user = $this->actingAsClub();
        $colleague = $this->addManager($user->club_id);
        $mailbox = $this->syncedMailbox($user->club_id);
        $this->putJson('/api/club/mailbox/notification-settings', ['in_app' => true, 'email_frequency' => 'daily'])->assertOk();

        $this->imap->deliver(1, subject: 'Question horaires');
        $this->syncMailbox($mailbox);
        Mail::assertNothingSent();

        $this->artisan('mailbox:notify-digest')->assertSuccessful();
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 1);
        Mail::assertSent(ClubMailboxNewMessagesMail::class, fn ($m) => $m->hasTo($user->email) && $m->kind === ClubMailboxNewMessagesMail::DAILY);
        Mail::assertNotSent(ClubMailboxNewMessagesMail::class, fn ($m) => $m->hasTo($colleague->email));

        // Deuxième passage le même jour : rien.
        $this->imap->deliver(2);
        $this->syncMailbox($mailbox);
        $this->artisan('mailbox:notify-digest')->assertSuccessful();
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 1);

        // Le lendemain : seulement ce qui n'a pas encore été signalé.
        Carbon::setTestNow(now()->addDay());
        try {
            $this->artisan('mailbox:notify-digest')->assertSuccessful();
        } finally {
            Carbon::setTestNow();
        }
        Mail::assertSent(ClubMailboxNewMessagesMail::class, 2);
        Mail::assertSent(ClubMailboxNewMessagesMail::class, fn ($m) => $m->total === 1 && count($m->lines) === 1 && $m->lines[0]['subject'] === 'Sujet');
    }

    #[Test]
    public function settings_are_personal_and_reserved_to_managers(): void
    {
        $user = $this->actingAsClub();
        $this->syncedMailbox($user->club_id);
        $this->putJson('/api/club/mailbox/notification-settings', ['in_app' => false, 'email_frequency' => 'daily'])->assertOk();

        $colleague = $this->addManager($user->club_id);
        Sanctum::actingAs($colleague);
        $this->getJson('/api/club/mailbox/notification-settings')->assertOk()
            ->assertJsonPath('data.in_app', true)
            ->assertJsonPath('data.email_frequency', 'never');

        $member = $this->addManager($user->club_id, 'member');
        Sanctum::actingAs($member);
        $this->getJson('/api/club/mailbox/notification-settings')->assertForbidden();
        $this->assertSame(1, ClubMailboxNotificationSetting::query()->count());
    }
}
