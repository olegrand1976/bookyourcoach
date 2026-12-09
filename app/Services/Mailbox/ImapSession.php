<?php

namespace App\Services\Mailbox;

use Carbon\CarbonInterface;

/**
 * Session IMAP sur le dossier INBOX. Toutes les lectures se font sans marquer lu
 * (BODY.PEEK) : le lot 1 ne modifie jamais la boîte.
 *
 * Chaque méthode lève ImapException en cas d'échec.
 */
interface ImapSession
{
    public function inboxStatus(): ImapInboxStatus;

    /**
     * UID des e-mails de INBOX dont l'UID est >= $fromUid (et reçus depuis $since
     * s'il est donné), triés par ordre croissant.
     *
     * @return list<int>
     */
    public function searchUids(int $fromUid, ?CarbonInterface $since = null): array;

    /**
     * @param  list<int>  $uids
     * @return list<ImapFetchedMessage> les e-mails encore présents ; les autres sont ignorés
     */
    public function fetchMessages(array $uids): array;

    /**
     * Contenu décodé d'une pièce jointe ; null si l'e-mail ou la partie n'existe plus.
     */
    public function fetchAttachment(int $uid, string $part): ?string;

    public function close(): void;
}
