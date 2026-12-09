<?php

namespace Tests\Fakes;

use App\Services\Mailbox\ImapInboxStatus;
use App\Services\Mailbox\ImapSession;
use Carbon\CarbonInterface;

/**
 * Session sur le serveur IMAP simulé.
 */
class FakeImapSession implements ImapSession
{
    public function __construct(private readonly FakeImapGateway $server) {}

    public function inboxStatus(): ImapInboxStatus
    {
        return new ImapInboxStatus($this->server->uidValidity, (int) (max(array_keys($this->server->messages) ?: [0]) + 1), count($this->server->messages));
    }

    public function searchUids(int $fromUid, ?CarbonInterface $since = null): array
    {
        $uids = [];
        foreach ($this->server->messages as $uid => $message) {
            if ($uid < $fromUid) {
                continue;
            }
            if ($since !== null && $message->date !== null && $message->date->lt($since)) {
                continue;
            }
            $uids[] = $uid;
        }

        return $uids;
    }

    public function fetchMessages(array $uids): array
    {
        $this->server->fetchCalls++;
        $out = [];
        foreach ($uids as $uid) {
            if (isset($this->server->messages[$uid])) {
                $this->server->fetchedUids[] = $uid;
                $out[] = $this->server->messages[$uid];
            }
        }

        return $out;
    }

    public function fetchAttachment(int $uid, string $part): ?string
    {
        if (! isset($this->server->messages[$uid])) {
            return null;
        }

        return $this->server->attachmentContents["{$uid}:{$part}"] ?? null;
    }

    public function close(): void {}
}
