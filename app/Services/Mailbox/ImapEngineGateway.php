<?php

namespace App\Services\Mailbox;

use Closure;
use DirectoryTree\ImapEngine\Connection\ConnectionInterface;
use DirectoryTree\ImapEngine\Exceptions\ImapCommandException;
use DirectoryTree\ImapEngine\Exceptions\ImapConnectionException;
use DirectoryTree\ImapEngine\Folder;
use DirectoryTree\ImapEngine\Mailbox;
use Throwable;

/**
 * Accès IMAP par directorytree/imapengine : client IMAP en PHP pur (sockets), sans
 * l'extension ext-imap retirée de PHP 8.4. Voir docs/SPEC_MESSAGERIE_MIROIR.md §F.
 */
class ImapEngineGateway implements ImapGateway
{
    /**
     * @param  (Closure(): ConnectionInterface)|null  $connectionFactory  connexion simulée (tests)
     */
    public function __construct(
        private readonly int $timeoutSeconds = 20,
        private readonly ?Closure $connectionFactory = null,
    ) {}

    public function open(ImapCredentials $credentials): ImapSession
    {
        $mailbox = Mailbox::make([
            'host' => $credentials->host,
            'port' => $credentials->port,
            'encryption' => $credentials->encryption,
            'username' => $credentials->username,
            'password' => $credentials->password(),
            'timeout' => $this->timeoutSeconds,
            'validate_cert' => true,
            // Jamais de journal du protocole : il contiendrait les e-mails.
            'debug' => false,
        ]);

        try {
            $mailbox->connect($this->connectionFactory ? ($this->connectionFactory)() : null);
        } catch (ImapCommandException $e) {
            $mailbox->disconnect();

            // Seule commande envoyée après l'accueil du serveur : LOGIN.
            throw ImapException::authentication($e);
        } catch (ImapConnectionException $e) {
            throw ImapException::unreachable($e);
        } catch (Throwable $e) {
            $mailbox->disconnect();

            throw ImapException::protocol($e);
        }

        // INBOX est un nom réservé (RFC 9051 §5.1) : inutile de le chercher par LIST.
        return new ImapEngineSession($mailbox, new Folder($mailbox, 'INBOX'));
    }
}
