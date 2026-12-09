<?php

namespace Tests\Fakes;

use App\Services\Mailbox\ImapAddress;
use App\Services\Mailbox\ImapAttachmentInfo;
use App\Services\Mailbox\ImapCredentials;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\ImapFetchedMessage;
use App\Services\Mailbox\ImapGateway;
use App\Services\Mailbox\ImapSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Serveur IMAP simulé (INBOX) : aucun accès réseau dans les tests.
 */
class FakeImapGateway implements ImapGateway
{
    public int $uidValidity = 1000;

    /** @var array<int, ImapFetchedMessage> */
    public array $messages = [];

    /** @var array<string, string> contenu des pièces, clé « uid:part » */
    public array $attachmentContents = [];

    /** Mot de passe attendu ; null : tout est accepté. */
    public ?string $expectedPassword = null;

    public bool $unreachable = false;

    /** @var list<ImapCredentials> */
    public array $opened = [];

    public int $fetchCalls = 0;

    /** @var list<int> */
    public array $fetchedUids = [];

    public function open(ImapCredentials $credentials): ImapSession
    {
        if ($this->unreachable) {
            throw ImapException::unreachable();
        }
        if ($this->expectedPassword !== null && $credentials->password() !== $this->expectedPassword) {
            throw ImapException::authentication();
        }
        $this->opened[] = $credentials;

        return new FakeImapSession($this);
    }

    /**
     * @param  list<ImapAttachmentInfo>  $attachments
     */
    public function deliver(
        int $uid,
        string $subject = 'Sujet',
        ?string $html = '<p>Bonjour</p>',
        ?string $text = 'Bonjour',
        ?CarbonInterface $date = null,
        array $attachments = [],
        bool $seen = false,
        ?string $messageId = null,
        string $from = 'parent@example.test',
    ): void {
        $this->messages[$uid] = new ImapFetchedMessage(
            uid: $uid,
            messageId: $messageId ?? "<msg-{$uid}@example.test>",
            subject: $subject,
            from: new ImapAddress($from, 'Expéditeur '.$uid),
            to: [new ImapAddress('info@example.test', 'Club')],
            cc: [],
            date: $date ?? Carbon::now()->subHours(1),
            text: $text,
            html: $html,
            attachments: $attachments,
            seen: $seen,
            size: 1234,
        );
        ksort($this->messages);
    }
}
