<?php

namespace Tests\Unit\Mailbox;

use App\Services\Mailbox\ImapFolderInfo;
use App\Services\Mailbox\MailboxFolderResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Dossiers « Envoyés », « Corbeille », « Archives » : Zimbra (MX Plan, attributs
 * SPECIAL-USE) et Exchange (Email Pro, noms anglais ou français, sans attribut).
 */
class MailboxFolderResolverTest extends TestCase
{
    private MailboxFolderResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new MailboxFolderResolver;
    }

    #[Test]
    public function zimbra_folders_are_found_by_their_special_use_attribute(): void
    {
        $folders = [
            new ImapFolderInfo('INBOX', 'INBOX', ['\\HasNoChildren']),
            // Un dossier nommé « Sent » sans attribut ne passe pas devant celui marqué \Sent.
            new ImapFolderInfo('Sent', 'Sent', ['\\HasNoChildren']),
            new ImapFolderInfo('Envoyés club', 'Envoyés club', ['\\HasNoChildren', '\\Sent']),
            new ImapFolderInfo('Trash', 'Trash', ['\\HasNoChildren', '\\Trash']),
            new ImapFolderInfo('Archives', 'Archives', ['\\HasNoChildren', '\\Archive']),
        ];

        $this->assertSame('Envoyés club', $this->resolver->resolve($folders, MailboxFolderResolver::SENT)?->path);
        $this->assertSame('Trash', $this->resolver->resolve($folders, MailboxFolderResolver::TRASH)?->path);
        $this->assertSame('Archives', $this->resolver->resolve($folders, MailboxFolderResolver::ARCHIVE)?->path);
    }

    #[Test]
    public function exchange_folders_are_found_by_name_in_english_or_french(): void
    {
        $english = [
            new ImapFolderInfo('INBOX', 'INBOX'),
            new ImapFolderInfo('Sent Items', 'Sent Items'),
            new ImapFolderInfo('Deleted Items', 'Deleted Items'),
            new ImapFolderInfo('Junk Email', 'Junk Email'),
        ];
        $this->assertSame('Sent Items', $this->resolver->resolve($english, MailboxFolderResolver::SENT)?->path);
        $this->assertSame('Deleted Items', $this->resolver->resolve($english, MailboxFolderResolver::TRASH)?->path);
        $this->assertNull($this->resolver->resolve($english, MailboxFolderResolver::ARCHIVE));

        $french = [
            new ImapFolderInfo('INBOX', 'INBOX'),
            new ImapFolderInfo('&AMk-l&AOk-ments envoy&AOk-s', 'Éléments envoyés'),
            new ImapFolderInfo('&AMk-l&AOk-ments supprim&AOk-s', 'Éléments supprimés'),
        ];
        // Le chemin brut (UTF-7 modifié) est celui à renvoyer au serveur.
        $this->assertSame('&AMk-l&AOk-ments envoy&AOk-s', $this->resolver->resolve($french, MailboxFolderResolver::SENT)?->path);
        $this->assertSame('&AMk-l&AOk-ments supprim&AOk-s', $this->resolver->resolve($french, MailboxFolderResolver::TRASH)?->path);
    }

    #[Test]
    public function unselectable_folders_and_unknown_paths_are_never_chosen(): void
    {
        $folders = [
            new ImapFolderInfo('INBOX', 'INBOX'),
            new ImapFolderInfo('Trash', 'Trash', ['\\Noselect', '\\Trash']),
            new ImapFolderInfo('Clients', 'Clients'),
        ];

        $this->assertNull($this->resolver->resolve($folders, MailboxFolderResolver::TRASH));
        $this->assertSame('Clients', $this->resolver->find($folders, 'Clients')?->path);
        $this->assertNull($this->resolver->find($folders, 'Trash'));
        $this->assertNull($this->resolver->find($folders, 'Autre'));
        $this->assertTrue(MailboxFolderResolver::isInbox('inbox'));
    }
}
