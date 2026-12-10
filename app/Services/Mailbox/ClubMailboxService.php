<?php

namespace App\Services\Mailbox;

use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxSentMessage;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * Connexion, déconnexion de la boîte commune du club et pièces jointes à la demande.
 */
class ClubMailboxService
{
    public function __construct(private readonly ImapGateway $gateway) {}

    /**
     * Teste la connexion (authentification + lecture de l'état de INBOX) puis enregistre.
     * Rien n'est enregistré si le test échoue.
     *
     * @param  array{email_address: string, imap_host: string, imap_port: int, username: string}  $settings
     *
     * @throws ImapException
     */
    public function connect(Club $club, User $user, array $settings, #[SensitiveParameter] string $password): ClubMailbox
    {
        $credentials = new ImapCredentials(
            host: $settings['imap_host'],
            port: (int) $settings['imap_port'],
            encryption: 'ssl',
            username: $settings['username'],
            password: $password,
        );

        $session = $this->gateway->open($credentials);
        try {
            $session->inboxStatus();
        } finally {
            $session->close();
        }

        return DB::transaction(function () use ($club, $user, $settings, $password) {
            $existing = ClubMailbox::query()->where('club_id', $club->id)->lockForUpdate()->first();

            // Autre boîte (adresse, serveur ou identifiant) : l'ancienne copie est effacée.
            if ($existing && ! $this->sameMailbox($existing, $settings)) {
                $this->deleteWithCopy($existing);
                $existing = null;
            }

            $mailbox = $existing ?? new ClubMailbox([
                'club_id' => $club->id,
                'status' => ClubMailbox::STATUS_NEVER_SYNCED,
                'last_uid' => 0,
                'sync_since' => now()->subDays(max(1, (int) config('bookyourcoach.mailbox.initial_days', 30))),
            ]);

            $mailbox->fill([
                'email_address' => $settings['email_address'],
                'imap_host' => $settings['imap_host'],
                'imap_port' => (int) $settings['imap_port'],
                'imap_encryption' => 'ssl',
                'username' => $settings['username'],
                'password' => $password,
                'last_error' => null,
                'last_error_at' => null,
                'connected_by_user_id' => $user->id,
                'connected_at' => now(),
            ]);
            if ($mailbox->exists) {
                $mailbox->status = $mailbox->last_synced_at ? ClubMailbox::STATUS_CONNECTED : ClubMailbox::STATUS_NEVER_SYNCED;
            }
            $mailbox->save();

            Log::info('Boîte e-mail du club connectée', [
                'club_id' => $club->id,
                'club_mailbox_id' => $mailbox->id,
                'user_id' => $user->id,
            ]);

            return $mailbox;
        });
    }

    /**
     * Déconnecte la boîte et efface toute sa copie (e-mails, curseur, mot de passe).
     *
     * @return int nombre d'e-mails effacés de la copie
     */
    public function disconnect(Club $club, User $user): int
    {
        $mailbox = ClubMailbox::query()->where('club_id', $club->id)->first();
        if (! $mailbox) {
            return 0;
        }

        // On laisse un passage en cours se terminer s'il est court ; sinon il s'arrêtera
        // de lui-même en constatant que la boîte n'existe plus.
        $lock = Cache::lock(MailboxSyncService::lockKey($mailbox->id), 60);
        $locked = false;
        try {
            $locked = (bool) $lock->block(5);
        } catch (LockTimeoutException) {
            $locked = false;
        }

        try {
            $deleted = DB::transaction(fn () => $this->deleteWithCopy($mailbox));
        } finally {
            if ($locked) {
                $lock->release();
            }
        }

        Log::info('Boîte e-mail du club déconnectée, copie effacée', [
            'club_id' => $club->id,
            'user_id' => $user->id,
            'messages_deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * Pièce jointe lue dans la boîte à la demande (jamais stockée).
     *
     * @return array{status: 'ok'|'not_found'|'too_large'|'gone', name?: string, content?: string}
     *
     * @throws ImapException
     */
    public function attachment(ClubMailbox $mailbox, ClubMailboxMessage $message, int $index): array
    {
        $info = ($message->attachments ?? [])[$index] ?? null;
        if (! is_array($info) || ! isset($info['part']) || $message->club_mailbox_id !== $mailbox->id) {
            return ['status' => 'not_found'];
        }

        $max = (int) config('bookyourcoach.mailbox.attachment_max_bytes', 25 * 1024 * 1024);
        if (isset($info['size']) && (int) $info['size'] > $max) {
            return ['status' => 'too_large'];
        }

        if ($message->uid_validity !== $mailbox->uid_validity) {
            return ['status' => 'gone'];
        }

        $session = $this->gateway->open($mailbox->credentials());
        try {
            $content = $session->fetchAttachment($message->uid, (string) $info['part']);
        } finally {
            $session->close();
        }

        if ($content === null) {
            // L'e-mail n'est plus dans la boîte : la copie suit.
            $message->delete();

            return ['status' => 'gone'];
        }

        if (strlen($content) > $max) {
            return ['status' => 'too_large'];
        }

        return ['status' => 'ok', 'name' => (string) ($info['name'] ?? 'piece-jointe'), 'content' => $content];
    }

    /**
     * @param  array{email_address: string, imap_host: string, username: string}  $settings
     */
    private function sameMailbox(ClubMailbox $mailbox, array $settings): bool
    {
        return strcasecmp($mailbox->email_address, $settings['email_address']) === 0
            && strcasecmp($mailbox->imap_host, $settings['imap_host']) === 0
            && strcasecmp($mailbox->username, $settings['username']) === 0;
    }

    private function deleteWithCopy(ClubMailbox $mailbox): int
    {
        // Journal des envois (destinataires, sujets) : effacé avec la copie.
        ClubMailboxSentMessage::query()
            ->where('club_id', $mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id)
            ->delete();

        $deleted = ClubMailboxMessage::query()
            ->where('club_id', $mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id)
            ->delete();
        $mailbox->delete();

        return $deleted;
    }
}
