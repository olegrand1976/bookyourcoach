<?php

namespace App\Services\Mailbox;

use Carbon\CarbonInterface;
use DirectoryTree\ImapEngine\Address;
use DirectoryTree\ImapEngine\BodyStructurePart;
use DirectoryTree\ImapEngine\Exceptions\ImapConnectionException;
use DirectoryTree\ImapEngine\Folder;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\Message;
use DirectoryTree\ImapEngine\Support\BodyPartDecoder;
use Throwable;

/**
 * Session sur INBOX. Les en-têtes et la structure MIME sont lus d'abord ; seuls les
 * corps texte et HTML sont ensuite téléchargés (les pièces jointes restent dans la
 * boîte). Lectures en BODY.PEEK : rien n'est marqué lu.
 *
 * Écritures (lots 3 et 4) : UID STORE ±\Seen / +\Answered, UID MOVE (seulement si le
 * serveur annonce MOVE : Exchange 2013 CU9 et suivants, Zimbra 8.8 et suivants ; sinon
 * refus, plutôt que COPY + \Deleted + EXPUNGE qui effacerait aussi les e-mails marqués
 * supprimés par un autre logiciel), APPEND sans attendre d'APPENDUID (UIDPLUS facultatif).
 */
class ImapEngineSession implements ImapSession
{
    public function __construct(
        private readonly Mailbox $mailbox,
        private readonly Folder $inbox,
    ) {}

    public function inboxStatus(): ImapInboxStatus
    {
        $status = $this->guard(fn () => $this->inbox->status());
        $uidValidity = (int) ($status['UIDVALIDITY'] ?? 0);

        if ($uidValidity <= 0) {
            throw ImapException::protocol();
        }

        return new ImapInboxStatus(
            uidValidity: $uidValidity,
            uidNext: isset($status['UIDNEXT']) ? (int) $status['UIDNEXT'] : null,
            messages: isset($status['MESSAGES']) ? (int) $status['MESSAGES'] : null,
        );
    }

    public function searchUids(int $fromUid, ?CarbonInterface $since = null): array
    {
        $fromUid = max(1, $fromUid);

        $uids = $this->guard(function () use ($fromUid, $since) {
            $query = $this->inbox->messages()->uid($fromUid, INF);
            if ($since !== null) {
                $query->since($since);
            }

            return $query->uids()->all();
        });

        // « UID n:* » renvoie toujours le dernier e-mail, même si son UID est < n.
        $uids = array_values(array_filter(array_map('intval', $uids), fn (int $uid) => $uid >= $fromUid));
        sort($uids);

        return $uids;
    }

    public function fetchMessages(array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        return $this->guard(function () use ($uids) {
            $messages = $this->inbox->messages()
                ->uid(array_values($uids))
                ->withHeaders()
                ->withFlags()
                ->withSize()
                ->withBodyStructure()
                ->setFetchOrderAsc()
                ->get();

            $fetched = [];
            foreach ($messages as $message) {
                $fetched[] = $this->toFetched($message);
            }

            return $fetched;
        });
    }

    public function fetchAttachment(int $uid, string $part): ?string
    {
        return $this->guard(function () use ($uid, $part) {
            /** @var Message|null $message */
            $message = $this->inbox->messages()->withBodyStructure()->find($uid);
            $structure = $message?->bodyStructure();
            $found = $structure?->find($part);

            if (! $found instanceof BodyStructurePart) {
                return null;
            }

            return BodyPartDecoder::binary($found, $message->bodyPart($part)) ?? '';
        });
    }

    public function folders(): array
    {
        return $this->guard(function () {
            $folders = [];
            foreach ($this->mailbox->folders()->get('*') as $folder) {
                $folders[] = new ImapFolderInfo(
                    path: $folder->path(),
                    name: $folder->name(),
                    flags: array_values(array_map('strval', $folder->flags())),
                );
            }

            return $folders;
        });
    }

    public function supportsMove(): bool
    {
        return $this->guard(fn () => in_array('MOVE', array_map('strtoupper', $this->mailbox->capabilities()), true));
    }

    public function setSeen(int $uid, bool $seen): bool
    {
        return $this->guard(function () use ($uid, $seen) {
            if (! $this->inInbox($uid)) {
                return false;
            }
            $this->mailbox->connection()->store(['\\Seen'], $uid, mode: $seen ? '+' : '-');

            return true;
        });
    }

    public function markAnswered(int $uid): bool
    {
        return $this->guard(function () use ($uid) {
            if (! $this->inInbox($uid)) {
                return false;
            }
            $this->mailbox->connection()->store(['\\Answered'], $uid, mode: '+');

            return true;
        });
    }

    public function moveTo(int $uid, string $folderPath): bool
    {
        if (! $this->supportsMove()) {
            throw ImapException::unsupported();
        }

        return $this->guard(function () use ($uid, $folderPath) {
            if (! $this->inInbox($uid)) {
                return false;
            }
            $this->mailbox->connection()->move($folderPath, $uid);

            return true;
        });
    }

    public function append(string $folderPath, string $rawMessage, array $flags = []): void
    {
        $this->guard(fn () => $this->mailbox->connection()->append($folderPath, $rawMessage, $flags ?: null));
    }

    public function close(): void
    {
        $this->mailbox->disconnect();
    }

    private function toFetched(Message $message): ImapFetchedMessage
    {
        $structure = $message->bodyStructure();
        $parts = $structure?->flatten() ?? [];

        $textPart = null;
        $htmlPart = null;
        $attachments = [];
        foreach ($parts as $part) {
            if ($part->isAttachment()) {
                $attachments[] = new ImapAttachmentInfo(
                    part: $part->partNumber(),
                    name: $this->cleanName($part->filename()) ?? 'piece-jointe',
                    contentType: strtolower($part->contentType()),
                    size: $this->decodedSize($part),
                );

                continue;
            }
            if ($textPart === null && $part->isText()) {
                $textPart = $part;
            } elseif ($htmlPart === null && $part->isHtml()) {
                $htmlPart = $part;
            }
        }

        return new ImapFetchedMessage(
            uid: $message->uid(),
            messageId: $message->messageId(),
            subject: $message->subject(),
            from: $this->address($message->from()),
            to: array_values(array_filter(array_map(fn ($a) => $this->address($a), $message->to()))),
            cc: array_values(array_filter(array_map(fn ($a) => $this->address($a), $message->cc()))),
            date: $message->date(),
            text: $textPart ? BodyPartDecoder::text($textPart, $message->bodyPart($textPart->partNumber())) : null,
            html: $htmlPart ? BodyPartDecoder::text($htmlPart, $message->bodyPart($htmlPart->partNumber())) : null,
            attachments: $attachments,
            seen: $message->isSeen(),
            size: $message->size(),
            replyTo: array_values(array_filter([$this->address($message->replyTo())])),
            references: $this->references($message),
        );
    }

    /** En-tête References réécrit proprement (« <id1> <id2> »), 50 identifiants au plus. */
    private function references(Message $message): ?string
    {
        $header = $message->header('References');
        if ($header === null) {
            return null;
        }

        $ids = [];
        foreach ($header->getParts() as $part) {
            $id = trim((string) $part->getValue(), " <>\t\r\n");
            if ($id !== '' && ! preg_match('/[\s<>]/', $id)) {
                $ids[] = '<'.$id.'>';
            }
        }

        return $ids === [] ? null : implode(' ', array_slice($ids, -50));
    }

    /** L'e-mail est-il encore dans INBOX ? (sélectionne INBOX au passage) */
    private function inInbox(int $uid): bool
    {
        $uids = $this->inbox->messages()->uid($uid)->uids()->all();

        return in_array($uid, array_map('intval', $uids), true);
    }

    private function address(?Address $address): ?ImapAddress
    {
        if ($address === null || trim($address->email()) === '') {
            return null;
        }

        return new ImapAddress(trim($address->email()), trim($address->name()) ?: null);
    }

    private function cleanName(?string $name): ?string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', (string) $name) ?? '');

        return $name === '' ? null : mb_substr($name, 0, 200);
    }

    /** Taille annoncée par le serveur (encodée) ramenée à la taille du fichier. */
    private function decodedSize(BodyStructurePart $part): ?int
    {
        $size = $part->size();
        if ($size === null) {
            return null;
        }

        return strtolower((string) $part->encoding()) === 'base64' ? (int) floor($size * 3 / 4) : $size;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guard(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ImapException $e) {
            throw $e;
        } catch (ImapConnectionException $e) {
            throw ImapException::unreachable($e);
        } catch (Throwable $e) {
            throw ImapException::protocol($e);
        }
    }
}
