<?php

namespace Tests\Feature\Mailbox;

use App\Models\ClubMailboxMessage;
use App\Services\Mailbox\ImapFolderInfo;
use App\Services\Mailbox\MailboxSyncService;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Messagerie miroir, lot 4 : actions écrites dans la boîte (serveur IMAP simulé) et
 * copie locale alignée, sans boucle avec la synchro.
 */
class ClubMailboxActionsTest extends TestCase
{
    use MailboxTestHelpers;

    private const MAILBOX_SECRET = 'SecretBoiteDeTest-58!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMailServers();
    }

    #[Test]
    public function marking_read_or_unread_is_written_to_the_mailbox_and_kept_by_the_next_sync(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $this->postJson("/api/club/mailbox/messages/{$message->id}/seen", ['seen' => true])
            ->assertOk()->assertJsonPath('data.read', true);
        $this->assertTrue($this->imap->seenFlags[1]);
        $this->assertNotNull($message->fresh()->read_at);

        $this->postJson("/api/club/mailbox/messages/{$message->id}/seen", ['seen' => false])
            ->assertOk()->assertJsonPath('data.read', false);
        $this->assertFalse($this->imap->seenFlags[1]);
        $this->assertNull($message->fresh()->read_at);

        // La synchro suivante ne recopie rien et ne touche pas à l'état local.
        $this->syncMailbox($mailbox);
        $this->assertSame(1, ClubMailboxMessage::query()->count());
        $this->assertNull($message->fresh()->read_at);
    }

    #[Test]
    public function deleting_moves_to_the_trash_never_expunges_and_the_copy_follows(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $this->imap->deliver(2);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $this->postJson("/api/club/mailbox/messages/{$message->id}/trash")
            ->assertOk()->assertJsonPath('data.folder', 'Trash');

        $this->assertSame([['uid' => 1, 'folder' => 'Trash']], $this->imap->moved);
        $this->assertNull(ClubMailboxMessage::query()->find($message->id));
        $this->assertSame('Trash', $mailbox->fresh()->trash_folder);

        // Pas de boucle : la synchro suivante ne recrée rien et ne retire rien d'autre.
        $report = $this->syncMailbox($mailbox);
        $this->assertSame(0, $report->fetched);
        $this->assertSame(0, $report->removed);
        $this->assertSame([2], ClubMailboxMessage::query()->pluck('uid')->all());
    }

    #[Test]
    public function exchange_folders_are_found_by_their_french_names(): void
    {
        $user = $this->actingAsClub();
        $this->imap->useExchangeFolders();
        $this->imap->deliver(1);
        $this->imap->deliver(2);
        $mailbox = $this->mailboxFor($user->club_id, 'pro1.mail.ovh.net');
        $this->syncMailbox($mailbox);

        $this->postJson('/api/club/mailbox/messages/'.$this->copiedMessage($mailbox, 1)->id.'/trash')
            ->assertOk()->assertJsonPath('data.folder', 'Éléments supprimés');
        $this->postJson('/api/club/mailbox/messages/'.$this->copiedMessage($mailbox, 2)->id.'/archive')
            ->assertOk()->assertJsonPath('data.folder', 'Archive');

        $this->assertSame([
            ['uid' => 1, 'folder' => '&AMk-l&AOk-ments supprim&AOk-s'],
            ['uid' => 2, 'folder' => 'Archive'],
        ], $this->imap->moved);

        $folders = $this->getJson('/api/club/mailbox/folders')->assertOk()->json('data.folders');
        $roles = array_column($folders, 'role', 'name');
        $this->assertSame('sent', $roles['Éléments envoyés']);
        $this->assertSame('trash', $roles['Éléments supprimés']);
    }

    #[Test]
    public function without_a_trash_folder_nothing_is_deleted(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);
        $this->imap->folders = [new ImapFolderInfo('INBOX', 'INBOX'), new ImapFolderInfo('Sent', 'Sent', ['\\Sent'])];

        $this->postJson("/api/club/mailbox/messages/{$message->id}/trash")
            ->assertStatus(422)->assertJsonPath('data.code', 'MAILBOX_FOLDER_NOT_FOUND');
        $this->assertSame([], $this->imap->moved);
        $this->assertNotNull($message->fresh());
    }

    #[Test]
    public function a_server_without_move_is_refused_rather_than_risking_an_expunge(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);
        $this->imap->supportsMove = false;

        $this->postJson("/api/club/mailbox/messages/{$message->id}/trash")
            ->assertStatus(422)->assertJsonPath('data.kind', 'unsupported');
        $this->assertNotNull($message->fresh());
    }

    #[Test]
    public function moving_to_a_chosen_folder_requires_an_existing_folder_other_than_the_inbox(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $this->postJson("/api/club/mailbox/messages/{$message->id}/move", ['folder' => 'INBOX'])->assertStatus(422);
        $this->postJson("/api/club/mailbox/messages/{$message->id}/move", ['folder' => 'N\'existe pas'])->assertStatus(422);
        $this->postJson("/api/club/mailbox/messages/{$message->id}/move", ['folder' => 'Archives'])
            ->assertOk()->assertJsonPath('data.folder', 'Archives');
        $this->assertSame([['uid' => 1, 'folder' => 'Archives']], $this->imap->moved);
    }

    #[Test]
    public function an_email_already_gone_from_the_mailbox_is_removed_from_the_copy(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);
        unset($this->imap->messages[1]);

        $this->postJson("/api/club/mailbox/messages/{$message->id}/seen", ['seen' => true])->assertNotFound();
        $this->assertNull(ClubMailboxMessage::query()->find($message->id));
    }

    #[Test]
    public function a_move_waits_for_a_running_sync_and_another_club_cannot_act(): void
    {
        $user = $this->actingAsClub();
        $this->imap->deliver(1);
        $mailbox = $this->syncedMailbox($user->club_id);
        $message = $this->copiedMessage($mailbox, 1);

        $lock = Cache::lock(MailboxSyncService::lockKey($mailbox->id), 60);
        $this->assertTrue($lock->get());
        try {
            $this->postJson("/api/club/mailbox/messages/{$message->id}/archive")->assertStatus(409);
        } finally {
            $lock->release();
        }
        $this->assertSame([], $this->imap->moved);

        $outsider = $this->otherClubManager();
        Sanctum::actingAs($outsider);
        $this->postJson("/api/club/mailbox/messages/{$message->id}/trash")->assertNotFound();
        $this->postJson("/api/club/mailbox/messages/{$message->id}/seen", ['seen' => true])->assertNotFound();
        $this->assertSame([], $this->imap->moved);
        $this->assertSame([], $this->imap->seenFlags);
    }
}
