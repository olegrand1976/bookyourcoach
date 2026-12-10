<?php

namespace Tests\Feature\Mailbox;

use App\Models\ClubMailbox;
use App\Models\ClubMailboxSentMessage;
use App\Services\Mailbox\ImapAttachmentInfo;
use App\Services\Mailbox\SmtpCredentials;
use App\Services\Mailbox\SmtpException;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Messagerie miroir, lot 3 : envoi par la boîte (SMTP simulé), copie dans « Envoyés »
 * (APPEND), fil conservé, journal, corps assaini, plafonds.
 */
class ClubMailboxSendTest extends TestCase
{
    use MailboxTestHelpers;

    private const MAILBOX_SECRET = 'SecretBoiteDeTest-77!';

    /** En-têtes d'un envoi de fichiers par le navigateur. */
    private const MULTIPART = ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMailServers();
    }

    #[Test]
    public function a_reply_keeps_the_thread_and_lands_in_the_sent_folder(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(
            1,
            subject: 'Stage de Noël',
            text: 'Reste-t-il de la place ?',
            html: null,
            messageId: '<parent-1@example.test>',
            from: 'parent@example.test',
            references: '<racine@example.test>',
        );
        $mailbox = $this->syncedMailbox($user->club_id);
        $mailbox->forceFill(['signature_html' => '<p>Le club</p>'])->save();
        $message = $this->copiedMessage($mailbox, 1);

        $draft = $this->getJson("/api/club/mailbox/messages/{$message->id}/draft?kind=reply")->assertOk()->json('data');
        $this->assertSame('RE : Stage de Noël', $draft['subject']);
        $this->assertSame('parent@example.test', $draft['to'][0]['email']);

        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        $this->postJson('/api/club/mailbox/send', [
            'kind' => 'reply',
            'source_message_id' => $message->id,
            'to' => ['parent@example.test'],
            'subject' => $draft['subject'],
            'body_html' => '<p>Oui, <strong>il reste</strong> 2 places.</p><script>alert(1)</script><img src="https://pixel.example.test/x.gif">',
            'mark_done' => true,
        ])->assertOk()
            ->assertJsonPath('data.kind', 'reply')
            ->assertJsonPath('data.copied_to_sent', true)
            ->assertJsonPath('data.sent_by.id', $user->id);

        $this->assertCount(1, $this->smtp->sent);
        $sent = $this->smtp->sent[0];
        /** @var SmtpCredentials $credentials */
        $credentials = $sent['credentials'];
        $this->assertSame('ssl0.ovh.net', $credentials->host);
        $this->assertSame(465, $credentials->port);
        $this->assertSame(SmtpCredentials::SSL, $credentials->encryption);
        $this->assertSame(self::MAILBOX_SECRET, $credentials->password());

        $email = $sent['email'];
        $this->assertSame('info@example.test', $email->getFrom()[0]->getAddress());
        $this->assertSame(['parent@example.test'], array_map(fn ($a) => $a->getAddress(), $email->getTo()));
        $this->assertSame([], $email->getCc(), 'aucune mise en copie automatique');
        $this->assertSame([], $email->getBcc());
        $this->assertSame('<parent-1@example.test>', $email->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertSame('<racine@example.test> <parent-1@example.test>', $email->getHeaders()->get('References')->getBodyAsString());

        $html = (string) $email->getHtmlBody();
        $this->assertStringContainsString('<strong>il reste</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('pixel.example.test', $html);
        $this->assertStringContainsString('Le club', $html, 'signature du club');
        $this->assertStringContainsString('Reste-t-il de la place ?', $html, 'original cité');
        $this->assertStringContainsString('il reste 2 places', (string) $email->getTextBody());

        // Copie dans « Envoyés » (MX Plan / Zimbra : dossier \Sent), lue, et \Answered sur l'original.
        $this->assertCount(1, $this->imap->appended);
        $this->assertSame('Sent', $this->imap->appended[0]['folder']);
        $this->assertSame(['\\Seen'], $this->imap->appended[0]['flags']);
        $this->assertStringContainsString('In-Reply-To: <parent-1@example.test>', $this->imap->appended[0]['raw']);
        $this->assertSame([1], $this->imap->answered);

        $message->refresh();
        $this->assertNotNull($message->answered_at);
        $this->assertSame('done', $message->status);
        $this->assertSame('Sent', $mailbox->fresh()->sent_folder);

        $journal = ClubMailboxSentMessage::query()->sole();
        $this->assertSame($user->id, $journal->user_id);
        $this->assertSame($message->id, $journal->source_message_id);
        $this->getJson('/api/club/mailbox/sent')->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson("/api/club/mailbox/messages/{$message->id}")->assertOk()->assertJsonPath('data.sent.0.kind', 'reply');

        foreach ($logged as $line) {
            $this->assertStringNotContainsString('parent@example.test', $line, 'aucune adresse dans les journaux');
            $this->assertStringNotContainsString('Stage de Noël', $line, 'aucun sujet dans les journaux');
            $this->assertStringNotContainsString(self::MAILBOX_SECRET, $line);
        }
    }

    #[Test]
    public function email_pro_sends_through_starttls_587_and_finds_the_french_exchange_sent_folder(): void
    {
        $user = $this->actingAsClub();
        $this->imap->useExchangeFolders();
        $this->imap->deliver(1, from: 'parent@example.test', cc: ['autre.parent@example.test', 'info@example.test']);
        $mailbox = $this->mailboxFor($user->club_id, 'pro2.mail.ovh.net');
        $this->syncMailbox($mailbox);
        $message = $this->copiedMessage($mailbox, 1);

        $draft = $this->getJson("/api/club/mailbox/messages/{$message->id}/draft?kind=reply_all")->assertOk()->json('data');
        $this->assertSame(['parent@example.test'], array_column($draft['to'], 'email'));
        // Les autres destinataires, jamais l'adresse de la boîte elle-même.
        $this->assertSame(['autre.parent@example.test'], array_column($draft['cc'], 'email'));

        $this->postJson('/api/club/mailbox/send', [
            'kind' => 'reply_all',
            'source_message_id' => $message->id,
            'to' => array_column($draft['to'], 'email'),
            'cc' => array_column($draft['cc'], 'email'),
            'subject' => $draft['subject'],
            'body_html' => '<p>Bonjour à tous</p>',
        ])->assertOk();

        $credentials = $this->smtp->sent[0]['credentials'];
        $this->assertSame('pro2.mail.ovh.net', $credentials->host);
        $this->assertSame(587, $credentials->port);
        $this->assertSame(SmtpCredentials::STARTTLS, $credentials->encryption);
        $this->assertSame('&AMk-l&AOk-ments envoy&AOk-s', $this->imap->appended[0]['folder'], 'chemin IMAP brut (UTF-7 modifié)');
    }

    #[Test]
    public function a_forward_carries_the_original_attachments_read_from_the_mailbox(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1, subject: 'Certificat', attachments: [new ImapAttachmentInfo('2', 'certificat.pdf', 'application/pdf', 9)]);
        $this->imap->attachmentContents['1:2'] = '%PDF-test';
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $draft = $this->getJson("/api/club/mailbox/messages/{$message->id}/draft?kind=forward")->assertOk()->json('data');
        $this->assertSame([], $draft['to']);
        $this->assertSame('TR : Certificat', $draft['subject']);

        $this->post('/api/club/mailbox/send', [
            'kind' => 'forward',
            'source_message_id' => $message->id,
            'to' => ['moniteur@example.test'],
            'subject' => $draft['subject'],
            'body_html' => '<p>Pour info</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('planning.txt', 'lundi 10 h')],
        ], self::MULTIPART)->assertOk()->assertJsonPath('data.attachments_count', 2);

        $email = $this->smtp->last();
        $names = array_map(fn ($part) => $part->getFilename(), $email->getAttachments());
        sort($names);
        $this->assertSame(['certificat.pdf', 'planning.txt'], $names);
        $this->assertNull($email->getHeaders()->get('In-Reply-To'), 'un transfert ne répond pas');
        $this->assertStringContainsString('Message transféré', (string) $email->getHtmlBody());
        $this->assertSame([], $this->imap->answered);
    }

    #[Test]
    public function a_new_message_has_no_thread_and_attachments_are_bounded(): void
    {
        $user = $this->actingAsClub();
        $mailbox = $this->syncedMailbox($user->club_id);
        config(['bookyourcoach.mailbox.send_total_max_bytes' => 1000]);

        $this->post('/api/club/mailbox/send', [
            'kind' => 'new',
            'to' => ['parent@example.test'],
            'subject' => 'Trop lourd',
            'body_html' => '<p>x</p>',
            'attachments' => [UploadedFile::fake()->createWithContent('gros.bin', str_repeat('a', 2000))],
        ], self::MULTIPART)->assertStatus(413);
        $this->assertSame([], $this->smtp->sent);

        $this->postJson('/api/club/mailbox/send', [
            'kind' => 'new',
            'to' => ['parent@example.test', 'parent@example.test'],
            'subject' => "Rentrée\r\nBcc: espion@example.test",
            'body_html' => '<p>Bonjour</p>',
        ])->assertOk()->assertJsonPath('data.kind', 'new');

        $email = $this->smtp->last();
        $this->assertNull($email->getHeaders()->get('In-Reply-To'));
        $this->assertNull($email->getHeaders()->get('References'));
        $this->assertSame([], $email->getBcc(), 'pas d\'injection d\'en-tête');
        $this->assertCount(1, $email->getTo(), 'adresse en double retirée');

        $this->postJson('/api/club/mailbox/send', ['kind' => 'new', 'to' => ['pas-une-adresse'], 'subject' => 'x'])
            ->assertStatus(422);
        $this->postJson('/api/club/mailbox/send', ['kind' => 'reply', 'to' => ['a@example.test'], 'subject' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('source_message_id');
        $this->assertCount(1, ClubMailboxSentMessage::all());
        $this->assertSame(ClubMailbox::STATUS_CONNECTED, $mailbox->fresh()->status);
    }

    #[Test]
    public function a_refused_smtp_login_is_explained_and_nothing_is_logged_as_sent(): void
    {
        $user = $this->actingAsClub();
        $this->syncedMailbox($user->club_id);
        $this->smtp->failWith = SmtpException::authentication();

        $response = $this->postJson('/api/club/mailbox/send', [
            'kind' => 'new', 'to' => ['parent@example.test'], 'subject' => 'Essai', 'body_html' => '<p>x</p>',
        ])->assertStatus(502)->assertJsonPath('data.code', 'MAILBOX_SEND_FAILED');

        $this->assertStringNotContainsString(self::MAILBOX_SECRET, $response->getContent());
        $this->assertSame(0, ClubMailboxSentMessage::query()->count());
        $this->assertSame([], $this->imap->appended);
    }

    #[Test]
    public function the_send_is_rate_limited_and_reserved_to_the_club_managers(): void
    {
        $user = $this->actingAsClub();
        $this->syncedMailbox($user->club_id);
        config(['bookyourcoach.mailbox.send_per_minute' => 2]);
        $payload = ['kind' => 'new', 'to' => ['parent@example.test'], 'subject' => 'Essai', 'body_html' => '<p>x</p>'];

        $this->postJson('/api/club/mailbox/send', $payload)->assertOk();
        $this->postJson('/api/club/mailbox/send', $payload)->assertOk();
        $this->postJson('/api/club/mailbox/send', $payload)->assertStatus(429);

        $member = $this->addManager($user->club_id, 'member');
        Sanctum::actingAs($member);
        $this->postJson('/api/club/mailbox/send', $payload)->assertForbidden();
        $this->assertCount(2, $this->smtp->sent);
    }

    #[Test]
    public function without_a_sent_folder_the_message_still_leaves_and_the_club_is_told(): void
    {
        $user = $this->actingAsClub();
        $this->syncedMailbox($user->club_id);
        $this->imap->folders = [new \App\Services\Mailbox\ImapFolderInfo('INBOX', 'INBOX')];

        $this->postJson('/api/club/mailbox/send', [
            'kind' => 'new', 'to' => ['parent@example.test'], 'subject' => 'Essai', 'body_html' => '<p>x</p>',
        ])->assertOk()->assertJsonPath('data.copied_to_sent', false);

        $this->assertStringContainsString('Envoyés', (string) $this->postJson('/api/club/mailbox/send', [
            'kind' => 'new', 'to' => ['parent@example.test'], 'subject' => 'Essai', 'body_html' => '<p>x</p>',
        ])->json('message'));
    }

    #[Test]
    public function the_signature_is_sanitized_and_needs_no_strong_confirmation(): void
    {
        $user = $this->actingAsClub();
        $this->syncedMailbox($user->club_id);

        $this->putJson('/api/club/mailbox/signature', ['signature_html' => '<p onclick="x()">Le <b>club</b><script>x</script></p>'])
            ->assertOk()
            ->assertJsonPath('data.mailbox.signature_html', '<p>Le <b>club</b></p>');
    }
}
