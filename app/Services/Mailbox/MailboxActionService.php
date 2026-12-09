<?php

namespace App\Services\Mailbox;

use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Actions miroir (lot 4) : écrites dans la boîte, puis dans la copie locale.
 *
 * - Lu / non lu : UID STORE ±\Seen, et read_at local.
 * - Archiver, déplacer, supprimer : UID MOVE hors de INBOX (supprimer = vers la
 *   corbeille, jamais de suppression définitive), puis la copie locale est retirée tout
 *   de suite. Sous le verrou de la synchro : un passage en cours ne peut pas recopier
 *   l'e-mail qu'on vient de déplacer (pas de boucle).
 * - E-mail déjà retiré de la boîte par ailleurs : la copie suit (« gone »).
 */
class MailboxActionService
{
    public const OK = 'ok';

    public const GONE = 'gone';

    public const NO_FOLDER = 'no_folder';

    public const BUSY = 'busy';

    public function __construct(
        private readonly ImapGateway $gateway,
        private readonly MailboxFolderResolver $resolver,
    ) {}

    /**
     * Dossiers de la boîte, avec le rôle reconnu (envoyés, corbeille, archives).
     *
     * @return list<array{path: string, name: string, role: ?string}>
     *
     * @throws ImapException
     */
    public function folders(ClubMailbox $mailbox): array
    {
        $session = $this->gateway->open($mailbox->credentials());
        try {
            $folders = $session->folders();
        } finally {
            $session->close();
        }

        $roles = $this->rememberRoles($mailbox, $folders);

        $out = [];
        foreach ($folders as $folder) {
            if (! $folder->selectable()) {
                continue;
            }
            $out[] = [
                'path' => $folder->path,
                'name' => $folder->name,
                'role' => array_search($folder->path, $roles, true) ?: null,
            ];
        }

        return $out;
    }

    /**
     * @throws ImapException
     */
    public function setSeen(ClubMailbox $mailbox, ClubMailboxMessage $message, User $user, bool $seen): string
    {
        if ($message->uid_validity !== $mailbox->uid_validity) {
            return $this->gone($message);
        }

        $session = $this->gateway->open($mailbox->credentials());
        try {
            $present = $session->setSeen($message->uid, $seen);
        } finally {
            $session->close();
        }

        if (! $present) {
            return $this->gone($message);
        }

        $message->forceFill($seen
            ? ['read_at' => $message->read_at ?? now(), 'read_by_user_id' => $message->read_by_user_id ?? $user->id]
            : ['read_at' => null, 'read_by_user_id' => null]
        )->save();

        return self::OK;
    }

    /**
     * Déplace l'e-mail vers le dossier de rôle $role (archive, trash) ou vers $path.
     *
     * @return array{status: string, folder?: string}
     *
     * @throws ImapException
     */
    public function move(ClubMailbox $mailbox, ClubMailboxMessage $message, User $user, ?string $role, ?string $path = null): array
    {
        if ($message->uid_validity !== $mailbox->uid_validity) {
            return ['status' => $this->gone($message)];
        }

        $lock = Cache::lock(MailboxSyncService::lockKey($mailbox->id), 60);
        try {
            $locked = (bool) $lock->block(5);
        } catch (LockTimeoutException) {
            $locked = false;
        }
        if (! $locked) {
            return ['status' => self::BUSY];
        }

        try {
            $session = $this->gateway->open($mailbox->credentials());
            try {
                $folders = $session->folders();
                $this->rememberRoles($mailbox, $folders);
                $target = $role !== null
                    ? $this->resolver->resolve($folders, $role)
                    : $this->resolver->find($folders, (string) $path);

                if ($target === null || MailboxFolderResolver::isInbox($target->path)) {
                    return ['status' => self::NO_FOLDER];
                }

                $present = $session->moveTo($message->uid, $target->path);
            } finally {
                $session->close();
            }

            if (! $present) {
                return ['status' => $this->gone($message)];
            }

            // L'e-mail n'est plus dans INBOX : la copie suit tout de suite.
            $message->delete();

            Log::info('Boîte e-mail du club : e-mail déplacé', [
                'club_id' => $mailbox->club_id,
                'club_mailbox_id' => $mailbox->id,
                'user_id' => $user->id,
                'role' => $role ?? 'folder',
            ]);

            return ['status' => self::OK, 'folder' => $target->name];
        } finally {
            $lock->release();
        }
    }

    /**
     * Retient les dossiers reconnus sur la boîte (affichés dans les réglages).
     *
     * @param  list<ImapFolderInfo>  $folders
     * @return array<string, string> rôle => chemin
     */
    public function rememberRoles(ClubMailbox $mailbox, array $folders): array
    {
        $roles = [];
        foreach ([MailboxFolderResolver::SENT, MailboxFolderResolver::TRASH, MailboxFolderResolver::ARCHIVE] as $role) {
            $folder = $this->resolver->resolve($folders, $role);
            if ($folder !== null) {
                $roles[$role] = $folder->path;
            }
        }

        $mailbox->forceFill([
            'sent_folder' => $roles[MailboxFolderResolver::SENT] ?? null,
            'trash_folder' => $roles[MailboxFolderResolver::TRASH] ?? null,
            'archive_folder' => $roles[MailboxFolderResolver::ARCHIVE] ?? null,
        ]);
        if ($mailbox->isDirty()) {
            $mailbox->save();
        }

        return $roles;
    }

    private function gone(ClubMailboxMessage $message): string
    {
        $message->delete();

        return self::GONE;
    }
}
