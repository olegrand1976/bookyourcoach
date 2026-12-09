<?php

namespace Tests\Fakes;

use App\Services\Mailbox\ImapAddress;
use App\Services\Mailbox\ImapAttachmentInfo;
use App\Services\Mailbox\ImapCredentials;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\ImapFetchedMessage;
use App\Services\Mailbox\ImapFolderInfo;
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

    /** @var list<ImapFolderInfo> dossiers de la boîte (défaut : Zimbra, attributs SPECIAL-USE) */
    public array $folders = [];

    public bool $supportsMove = true;

    /** @var array<int, bool> état \Seen écrit dans la boîte, par UID */
    public array $seenFlags = [];

    /** @var list<int> UID marqués \Answered */
    public array $answered = [];

    /** @var list<array{uid: int, folder: string}> */
    public array $moved = [];

    /** @var list<array{folder: string, raw: string, flags: list<string>}> */
    public array $appended = [];

    public int $folderListings = 0;

    public function __construct()
    {
        $this->useZimbraFolders();
    }

    /** MX Plan (Zimbra) : noms anglais et attributs SPECIAL-USE. */
    public function useZimbraFolders(): void
    {
        $this->folders = [
            new ImapFolderInfo('INBOX', 'INBOX', ['\\HasNoChildren']),
            new ImapFolderInfo('Drafts', 'Drafts', ['\\HasNoChildren', '\\Drafts']),
            new ImapFolderInfo('Sent', 'Sent', ['\\HasNoChildren', '\\Sent']),
            new ImapFolderInfo('Trash', 'Trash', ['\\HasNoChildren', '\\Trash']),
            new ImapFolderInfo('Junk', 'Junk', ['\\HasNoChildren', '\\Junk']),
            new ImapFolderInfo('Archives', 'Archives', ['\\HasNoChildren']),
        ];
    }

    /** Email Pro (Exchange), boîte en français : sans attribut SPECIAL-USE, noms localisés. */
    public function useExchangeFolders(bool $french = true): void
    {
        $this->folders = $french ? [
            new ImapFolderInfo('INBOX', 'INBOX', ['\\HasNoChildren']),
            new ImapFolderInfo('Brouillons', 'Brouillons', ['\\HasNoChildren']),
            new ImapFolderInfo('&AMk-l&AOk-ments envoy&AOk-s', 'Éléments envoyés', ['\\HasNoChildren']),
            new ImapFolderInfo('&AMk-l&AOk-ments supprim&AOk-s', 'Éléments supprimés', ['\\HasNoChildren']),
            new ImapFolderInfo('Courrier ind&AOk-sirable', 'Courrier indésirable', ['\\HasNoChildren']),
            new ImapFolderInfo('Archive', 'Archive', ['\\HasNoChildren']),
        ] : [
            new ImapFolderInfo('INBOX', 'INBOX', ['\\HasNoChildren']),
            new ImapFolderInfo('Drafts', 'Drafts', ['\\HasNoChildren']),
            new ImapFolderInfo('Sent Items', 'Sent Items', ['\\HasNoChildren']),
            new ImapFolderInfo('Deleted Items', 'Deleted Items', ['\\HasNoChildren']),
            new ImapFolderInfo('Junk Email', 'Junk Email', ['\\HasNoChildren']),
        ];
    }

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
        array $cc = [],
        array $replyTo = [],
        ?string $references = null,
    ): void {
        $this->messages[$uid] = new ImapFetchedMessage(
            uid: $uid,
            messageId: $messageId ?? "<msg-{$uid}@example.test>",
            subject: $subject,
            from: new ImapAddress($from, 'Expéditeur '.$uid),
            to: [new ImapAddress('info@example.test', 'Club')],
            cc: array_map(fn (string $email) => new ImapAddress($email, null), $cc),
            date: $date ?? Carbon::now()->subHours(1),
            text: $text,
            html: $html,
            attachments: $attachments,
            seen: $seen,
            size: 1234,
            replyTo: array_map(fn (string $email) => new ImapAddress($email, null), $replyTo),
            references: $references,
        );
        ksort($this->messages);
    }
}
