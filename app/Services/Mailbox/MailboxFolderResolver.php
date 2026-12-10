<?php

namespace App\Services\Mailbox;

/**
 * Trouve les dossiers « Envoyés », « Corbeille » et « Archives » d'une boîte.
 *
 * 1. Attribut SPECIAL-USE renvoyé par LIST (RFC 6154 : \Sent, \Trash, \Archive) : Zimbra
 *    (MX Plan) le donne ; Exchange (Email Pro) ne l'annonce pas toujours.
 * 2. Sinon, nom connu, dans l'ordre : Exchange en anglais (« Sent Items », « Deleted
 *    Items »), Exchange en français (« Éléments envoyés », « Éléments supprimés » : Exchange
 *    nomme les dossiers dans la langue de la boîte), Zimbra et autres (« Sent », « Trash »),
 *    puis les variantes sous INBOX (« INBOX.Sent », serveurs Courier/Dovecot).
 *
 * Aucune création de dossier : sans dossier trouvé, l'action le dit (jamais de
 * suppression définitive à la place de la corbeille).
 */
class MailboxFolderResolver
{
    public const SENT = 'sent';

    public const TRASH = 'trash';

    public const ARCHIVE = 'archive';

    private const SPECIAL_USE = [
        self::SENT => '\\Sent',
        self::TRASH => '\\Trash',
        self::ARCHIVE => '\\Archive',
    ];

    private const NAMES = [
        self::SENT => ['Sent Items', 'Éléments envoyés', 'Sent', 'Sent Messages', 'Envoyés', 'Messages envoyés', 'INBOX.Sent', 'INBOX/Sent'],
        self::TRASH => ['Deleted Items', 'Éléments supprimés', 'Trash', 'Corbeille', 'Deleted Messages', 'INBOX.Trash', 'INBOX/Trash'],
        self::ARCHIVE => ['Archive', 'Archives', 'INBOX.Archive', 'INBOX/Archive', 'INBOX.Archives'],
    ];

    /**
     * @param  list<ImapFolderInfo>  $folders
     */
    public function resolve(array $folders, string $role): ?ImapFolderInfo
    {
        $selectable = array_values(array_filter($folders, fn (ImapFolderInfo $f) => $f->selectable()));

        $flag = self::SPECIAL_USE[$role] ?? null;
        if ($flag !== null) {
            foreach ($selectable as $folder) {
                if ($folder->hasFlag($flag)) {
                    return $folder;
                }
            }
        }

        foreach (self::NAMES[$role] ?? [] as $name) {
            foreach ($selectable as $folder) {
                if ($this->same($folder->path, $name) || $this->same($folder->name, $name)) {
                    return $folder;
                }
            }
        }

        return null;
    }

    /**
     * Dossier choisi par l'utilisateur : doit exister dans la boîte et accepter des e-mails.
     *
     * @param  list<ImapFolderInfo>  $folders
     */
    public function find(array $folders, string $path): ?ImapFolderInfo
    {
        foreach ($folders as $folder) {
            if ($folder->path === $path && $folder->selectable()) {
                return $folder;
            }
        }

        return null;
    }

    public static function isInbox(string $path): bool
    {
        return strcasecmp($path, 'INBOX') === 0;
    }

    private function same(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }
}
