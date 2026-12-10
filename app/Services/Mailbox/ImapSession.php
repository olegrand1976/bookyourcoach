<?php

namespace App\Services\Mailbox;

use Carbon\CarbonInterface;

/**
 * Session IMAP sur le dossier INBOX. Toutes les lectures se font sans marquer lu
 * (BODY.PEEK). Les écritures dans la boîte (lots 3 et 4) sont explicites : drapeaux
 * \Seen et \Answered, déplacement (UID MOVE), dépôt dans « Envoyés » (APPEND).
 * Jamais de suppression définitive (\Deleted + EXPUNGE).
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

    /**
     * Dossiers de la boîte (LIST "" "*").
     *
     * @return list<ImapFolderInfo>
     */
    public function folders(): array;

    /** Le serveur sait-il déplacer un e-mail d'un bloc (extension MOVE, RFC 6851) ? */
    public function supportsMove(): bool;

    /**
     * Ajoute ou retire \Seen sur un e-mail de INBOX.
     *
     * @return bool false si l'e-mail n'est plus dans INBOX
     */
    public function setSeen(int $uid, bool $seen): bool;

    /**
     * Ajoute \Answered sur un e-mail de INBOX.
     *
     * @return bool false si l'e-mail n'est plus dans INBOX
     */
    public function markAnswered(int $uid): bool;

    /**
     * Déplace un e-mail de INBOX vers un autre dossier (UID MOVE).
     *
     * @return bool false si l'e-mail n'est plus dans INBOX
     *
     * @throws ImapException kind « unsupported » si le serveur n'a pas MOVE
     */
    public function moveTo(int $uid, string $folderPath): bool;

    /**
     * Dépose un message (RFC 5322 brut) dans un dossier (APPEND).
     *
     * @param  list<string>  $flags
     */
    public function append(string $folderPath, string $rawMessage, array $flags = []): void;

    public function close(): void;
}
