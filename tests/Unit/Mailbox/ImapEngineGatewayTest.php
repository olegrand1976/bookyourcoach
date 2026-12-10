<?php

namespace Tests\Unit\Mailbox;

use App\Services\Mailbox\ImapCredentials;
use App\Services\Mailbox\ImapEngineGateway;
use App\Services\Mailbox\ImapException;
use DirectoryTree\ImapEngine\Connection\ImapConnection;
use DirectoryTree\ImapEngine\Connection\Streams\FakeStream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Adaptateur directorytree/imapengine rejoué sur un flux IMAP simulé (FakeStream de la
 * bibliothèque) : commandes envoyées et réponses du serveur, sans réseau.
 */
class ImapEngineGatewayTest extends TestCase
{
    private function gateway(FakeStream $stream): ImapEngineGateway
    {
        $stream->open();

        return new ImapEngineGateway(5, fn () => new ImapConnection($stream));
    }

    private function credentials(): ImapCredentials
    {
        return new ImapCredentials('ssl0.ovh.net', 993, 'ssl', 'info@example.test', 'secret-de-test');
    }

    #[Test]
    public function a_refused_login_is_reported_as_an_authentication_error(): void
    {
        $stream = new FakeStream;
        $stream->feed([
            '* OK IMAP4rev1 ready',
            'TAG1 NO [AUTHENTICATIONFAILED] Authentication failed.',
        ]);

        try {
            $this->gateway($stream)->open($this->credentials());
            $this->fail('ImapException attendue');
        } catch (ImapException $e) {
            $this->assertSame(ImapException::AUTHENTICATION, $e->kind);
            $this->assertStringNotContainsString('secret-de-test', $e->getMessage());
        }
    }

    #[Test]
    public function status_search_and_fetch_read_the_inbox_without_marking_it_read(): void
    {
        $header = "From: Alice <alice@example.test>\r\n"
            ."To: Club <info@example.test>\r\n"
            ."Subject: Inscription\r\n"
            ."Date: Tue, 08 Dec 2026 10:00:00 +0100\r\n"
            ."Message-ID: <m7@example.test>\r\n"
            ."Reply-To: Secretariat <secretariat@example.test>\r\n"
            ."References: <racine@example.test>\r\n <m6@example.test>\r\n\r\n";
        $structure = '((("TEXT" "PLAIN" ("CHARSET" "utf-8") NIL NIL "7BIT" 7 1 NIL NIL NIL NIL)'
            .'("TEXT" "HTML" ("CHARSET" "utf-8") NIL NIL "7BIT" 14 1 NIL NIL NIL NIL) "ALTERNATIVE" ("BOUNDARY" "b1") NIL NIL NIL)'
            .'("APPLICATION" "PDF" ("NAME" "doc.pdf") NIL NIL "BASE64" 12 NIL ("ATTACHMENT" ("FILENAME" "doc.pdf")) NIL NIL)'
            .' "MIXED" ("BOUNDARY" "b0") NIL NIL NIL)';

        $stream = new FakeStream;
        $stream->feed([
            '* OK IMAP4rev1 ready',
            'TAG1 OK LOGIN completed',
            '* STATUS "INBOX" (MESSAGES 1 UNSEEN 1 RECENT 0 UIDNEXT 8 UIDVALIDITY 4242)',
            'TAG2 OK STATUS completed',
            '* 1 EXISTS',
            'TAG3 OK [READ-WRITE] SELECT completed',
            '* SEARCH 7',
            'TAG4 OK SEARCH completed',
            '* 1 EXISTS',
            'TAG5 OK [READ-WRITE] SELECT completed',
            '* SEARCH 7',
            'TAG6 OK SEARCH completed',
        ]);
        $stream->feedRaw([
            '* 1 FETCH (UID 7 FLAGS () RFC822.SIZE 900 BODY[HEADER] {'.strlen($header)."}\r\n".$header.' BODYSTRUCTURE '.$structure.")\r\n",
            "TAG7 OK FETCH completed\r\n",
            "* 1 FETCH (UID 7 BODY[1.1] {7}\r\nBonjour)\r\n",
            "TAG8 OK FETCH completed\r\n",
            "* 1 FETCH (UID 7 BODY[1.2] {14}\r\n<p>Bonjour</p>)\r\n",
            "TAG9 OK FETCH completed\r\n",
        ]);

        $session = $this->gateway($stream)->open($this->credentials());

        $this->assertSame(4242, $session->inboxStatus()->uidValidity);
        $this->assertSame([7], $session->searchUids(7));

        $messages = $session->fetchMessages([7]);
        $this->assertCount(1, $messages);
        $message = $messages[0];
        $this->assertSame(7, $message->uid);
        $this->assertSame('Inscription', $message->subject);
        $this->assertSame('alice@example.test', $message->from?->email);
        $this->assertSame('Alice', $message->from?->name);
        $this->assertSame('info@example.test', $message->to[0]->email);
        $this->assertSame('Bonjour', $message->text);
        $this->assertSame('<p>Bonjour</p>', $message->html);
        $this->assertFalse($message->seen);
        $this->assertSame('secretariat@example.test', $message->replyTo[0]->email);
        $this->assertSame('<racine@example.test> <m6@example.test>', $message->references);
        $this->assertCount(1, $message->attachments);
        $this->assertSame('2', $message->attachments[0]->part);
        $this->assertSame('doc.pdf', $message->attachments[0]->name);
        $this->assertSame(9, $message->attachments[0]->size);

        // Lecture sans marquer lu, jamais de mot de passe ailleurs que dans LOGIN.
        $stream->assertWritten('UID FETCH 7 (FLAGS RFC822.SIZE BODY.PEEK[HEADER] BODYSTRUCTURE)');
        $stream->assertWritten('UID FETCH 7 (BODY.PEEK[1.1])');
        $stream->assertNotWritten('BODY[1.1]');
        $stream->assertNotWritten('STORE');
    }

    #[Test]
    public function exchange_folders_move_flags_and_append_use_the_raw_folder_paths(): void
    {
        $stream = new FakeStream;
        $stream->feed([
            '* OK The Microsoft Exchange IMAP4 service is ready.',
            'TAG1 OK LOGIN completed.',
            // Email Pro (Exchange) : pas d'attribut SPECIAL-USE, noms dans la langue de la boîte.
            '* LIST (\\HasNoChildren) "/" INBOX',
            '* LIST (\\HasNoChildren) "/" "&AMk-l&AOk-ments envoy&AOk-s"',
            '* LIST (\\HasNoChildren) "/" "&AMk-l&AOk-ments supprim&AOk-s"',
            'TAG2 OK LIST completed.',
            '* CAPABILITY IMAP4 IMAP4rev1 AUTH=PLAIN UIDPLUS MOVE ID UNSELECT CHILDREN IDLE NAMESPACE LITERAL+',
            'TAG3 OK CAPABILITY completed.',
            '* 1 EXISTS',
            'TAG4 OK [READ-WRITE] SELECT completed.',
            '* SEARCH 7',
            'TAG5 OK SEARCH completed.',
            '* OK [COPYUID 77 7 12]',
            '* 1 EXPUNGE',
            'TAG6 OK MOVE completed.',
            '* 0 EXISTS',
            'TAG7 OK [READ-WRITE] SELECT completed.',
            '* SEARCH',
            'TAG8 OK SEARCH completed.',
            '+ Ready for additional command text.',
            'TAG9 OK APPEND completed.',
        ]);

        $session = $this->gateway($stream)->open($this->credentials());

        $folders = $session->folders();
        $this->assertSame(['INBOX', 'Éléments envoyés', 'Éléments supprimés'], array_map(fn ($f) => $f->name, $folders));
        $this->assertSame('&AMk-l&AOk-ments supprim&AOk-s', $folders[2]->path);
        $stream->assertWritten('TAG2 LIST "" "*"');

        $this->assertTrue($session->supportsMove());
        $this->assertTrue($session->moveTo(7, $folders[2]->path));
        $stream->assertWritten('TAG6 UID MOVE 7 "&AMk-l&AOk-ments supprim&AOk-s"');

        // E-mail déjà parti : rien n'est écrit.
        $this->assertFalse($session->setSeen(7, true));
        $stream->assertNotWritten('STORE');

        $session->append($folders[1]->path, "Subject: x\r\n\r\nCorps", ['\\Seen']);
        $stream->assertWritten('TAG9 APPEND "&AMk-l&AOk-ments envoy&AOk-s" (\\Seen) {19}');
        $stream->assertNotWritten('EXPUNGE');
    }

    #[Test]
    public function seen_and_answered_flags_are_stored_on_the_uid_only(): void
    {
        $stream = new FakeStream;
        $stream->feed([
            '* OK IMAP4rev1 ready',
            'TAG1 OK LOGIN completed',
            '* 1 EXISTS',
            'TAG2 OK [READ-WRITE] SELECT completed',
            '* SEARCH 7',
            'TAG3 OK SEARCH completed',
            'TAG4 OK STORE completed',
            '* 1 EXISTS',
            'TAG5 OK [READ-WRITE] SELECT completed',
            '* SEARCH 7',
            'TAG6 OK SEARCH completed',
            'TAG7 OK STORE completed',
        ]);

        $session = $this->gateway($stream)->open($this->credentials());

        $this->assertTrue($session->setSeen(7, false));
        $stream->assertWritten('TAG4 UID STORE 7 -FLAGS.SILENT (\\Seen)');
        $this->assertTrue($session->markAnswered(7));
        $stream->assertWritten('TAG7 UID STORE 7 +FLAGS.SILENT (\\Answered)');
    }

    #[Test]
    public function a_server_without_move_is_refused_before_any_write(): void
    {
        $stream = new FakeStream;
        $stream->feed([
            '* OK IMAP4rev1 ready',
            'TAG1 OK LOGIN completed',
            '* CAPABILITY IMAP4rev1 UIDPLUS',
            'TAG2 OK CAPABILITY completed',
        ]);

        $session = $this->gateway($stream)->open($this->credentials());

        try {
            $session->moveTo(7, 'Trash');
            $this->fail('ImapException attendue');
        } catch (ImapException $e) {
            $this->assertSame(ImapException::UNSUPPORTED, $e->kind);
        }
        $stream->assertNotWritten('MOVE');
        $stream->assertNotWritten('COPY');
        $stream->assertNotWritten('STORE');
    }
}
