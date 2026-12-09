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
            ."Message-ID: <m7@example.test>\r\n\r\n";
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
}
