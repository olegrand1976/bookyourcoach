<?php

namespace App\Services\Mailbox;

/**
 * Accès IMAP (port) : implémenté par ImapEngineGateway, remplacé par un faux dans les
 * tests (aucun accès réseau).
 */
interface ImapGateway
{
    /**
     * Ouvre une session authentifiée sur la boîte.
     *
     * @throws ImapException
     */
    public function open(ImapCredentials $credentials): ImapSession;
}
