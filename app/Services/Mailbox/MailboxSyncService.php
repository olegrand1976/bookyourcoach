<?php

namespace App\Services\Mailbox;

use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxSentMessage;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Synchro entrante d'une boîte commune (INBOX), incrémentale par UID.
 *
 * - Curseur : (UIDVALIDITY, dernier UID copié). Les UID ne se réutilisent pas tant que
 *   UIDVALIDITY ne change pas (RFC 9051 §2.3.1.1) ; s'il change, la copie est refaite
 *   depuis le début (30 jours), l'état « lu » local étant repris par Message-ID.
 * - Idempotente : clé unique (boîte, UIDVALIDITY, UID) et curseur avancé dans la même
 *   transaction que les e-mails copiés ; un passage interrompu reprend où il en était.
 * - Miroir : un e-mail retiré de INBOX (supprimé, déplacé) disparaît de la copie.
 * - Conservation : copie purgée au-delà de retention_days (l'e-mail reste dans la boîte).
 * - Verrou par boîte : deux passages ne se chevauchent jamais.
 */
class MailboxSyncService
{
    private const FETCH_CHUNK = 10;

    /** @var list<int> e-mails copiés pendant ce passage et à signaler aux responsables */
    private array $notifiable = [];

    public function __construct(
        private readonly ImapGateway $gateway,
        private readonly MailHtmlSanitizer $sanitizer,
        private readonly MailboxNotifier $notifier,
    ) {}

    public function sync(ClubMailbox $mailbox, bool $dryRun = false): MailboxSyncReport
    {
        $lock = Cache::lock(self::lockKey($mailbox->id), $this->config('lock_seconds', 600));
        if (! $lock->get()) {
            return MailboxSyncReport::locked();
        }

        $session = null;
        $this->notifiable = [];
        try {
            $session = $this->gateway->open($mailbox->credentials());
            $report = $this->run($mailbox, $session, $dryRun);

            if (! $dryRun && $this->stillConnected($mailbox)) {
                $mailbox->forceFill([
                    'status' => ClubMailbox::STATUS_CONNECTED,
                    'last_error' => null,
                    'last_error_at' => null,
                    'last_synced_at' => now(),
                ])->save();

                // Après la copie : pastille, cloche et e-mail selon le réglage de chacun.
                // Un échec de notification ne fait jamais échouer la synchro.
                try {
                    $this->notifier->afterSync($mailbox, $this->notifiable);
                } catch (\Throwable $e) {
                    Log::warning('Boîte e-mail du club : notification des nouveaux e-mails en échec', [
                        'club_id' => $mailbox->club_id,
                        'club_mailbox_id' => $mailbox->id,
                        'cause' => $e::class,
                    ]);
                }
            }

            return $report;
        } catch (ImapException $e) {
            Log::warning('Boîte e-mail du club : synchro en échec', [
                'club_id' => $mailbox->club_id,
                'club_mailbox_id' => $mailbox->id,
                'kind' => $e->kind,
                'cause' => $e->getPrevious() ? $e->getPrevious()::class : null,
            ]);

            if (! $dryRun && $this->stillConnected($mailbox)) {
                $mailbox->forceFill([
                    'status' => ClubMailbox::STATUS_ERROR,
                    'last_error' => $e->getMessage(),
                    'last_error_at' => now(),
                ])->save();
            }

            return MailboxSyncReport::failed($e->getMessage(), $dryRun);
        } finally {
            $session?->close();
            $lock->release();
        }
    }

    public static function lockKey(int $mailboxId): string
    {
        return 'club-mailbox-sync:'.$mailboxId;
    }

    private function run(ClubMailbox $mailbox, ImapSession $session, bool $dryRun): MailboxSyncReport
    {
        $status = $session->inboxStatus();
        $initialSince = now()->subDays(max(1, $this->config('initial_days', 30)));

        $changed = $mailbox->uid_validity !== null && $mailbox->uid_validity !== $status->uidValidity;
        // Premier passage ou copie refaite : rien n'est « nouveau » pour les responsables.
        $notify = ! $changed && $mailbox->uid_validity !== null;
        $previousByMessageId = [];

        if (! $dryRun && ($changed || $mailbox->uid_validity === null)) {
            if ($changed) {
                // L'état « lu » local et le métier (statut, attribution, note, rattachements)
                // survivent au changement d'UIDVALIDITY, par Message-ID.
                $previousByMessageId = $mailbox->messages()
                    ->whereNotNull('message_id')
                    ->get(array_merge(['message_id', 'read_at', 'read_by_user_id'], ClubMailboxMessage::WORKFLOW_FIELDS))
                    ->keyBy('message_id')
                    ->map(fn (ClubMailboxMessage $m) => $m->getAttributes())
                    ->all();
            }

            DB::transaction(function () use ($mailbox, $status, $changed, $initialSince) {
                if ($changed) {
                    $mailbox->messages()->delete();
                }
                $mailbox->forceFill([
                    'uid_validity' => $status->uidValidity,
                    'last_uid' => 0,
                    'sync_since' => $changed ? $initialSince : ($mailbox->sync_since ?? $initialSince),
                ])->save();
            });
        }

        $since = ($changed || $mailbox->sync_since === null) ? $initialSince : $mailbox->sync_since;
        $lastUid = $changed ? 0 : (int) $mailbox->last_uid;

        $uids = $session->searchUids($lastUid + 1, $since->copy()->startOfDay());
        $batch = array_slice($uids, 0, max(1, $this->config('max_messages_per_pass', 100)));
        $pending = count($uids) - count($batch);

        if ($dryRun) {
            return new MailboxSyncReport(
                MailboxSyncReport::OK,
                fetched: count($batch),
                pending: $pending,
                removed: $changed ? 0 : count($this->missingLocalUids($mailbox, $session, $status->uidValidity)),
                purged: $this->purgeQuery($mailbox)?->count() ?? 0,
                uidValidityChanged: $changed,
                dryRun: true,
            );
        }

        $fetched = 0;
        foreach (array_chunk($batch, self::FETCH_CHUNK) as $chunk) {
            $messages = $session->fetchMessages($chunk);

            $continue = DB::transaction(function () use ($mailbox, $messages, $chunk, $status, $previousByMessageId, $notify) {
                // Boîte déconnectée pendant le passage : on s'arrête sans rien écrire.
                if (! ClubMailbox::query()->whereKey($mailbox->id)->lockForUpdate()->exists()) {
                    return false;
                }

                foreach ($messages as $message) {
                    $this->store($mailbox, $status->uidValidity, $message, $previousByMessageId, $notify);
                }
                $mailbox->forceFill(['last_uid' => max($chunk)])->save();

                return true;
            });

            if (! $continue) {
                return new MailboxSyncReport(MailboxSyncReport::OK, fetched: $fetched);
            }
            $fetched += count($messages);
        }

        $missing = $this->missingLocalUids($mailbox, $session, $status->uidValidity);
        $removed = 0;
        foreach (array_chunk($missing, 500) as $chunk) {
            $removed += $mailbox->messages()
                ->where('uid_validity', $status->uidValidity)
                ->whereIn('uid', $chunk)
                ->delete();
        }

        $purged = $this->purgeQuery($mailbox)?->delete() ?? 0;
        // Journal des envois : même durée de conservation que la copie.
        if (($days = $this->config('retention_days', 90)) > 0) {
            ClubMailboxSentMessage::query()
                ->where('club_id', $mailbox->club_id)
                ->where('club_mailbox_id', $mailbox->id)
                ->where('sent_at', '<', now()->subDays($days))
                ->delete();
        }

        return new MailboxSyncReport(
            MailboxSyncReport::OK,
            fetched: $fetched,
            pending: $pending,
            removed: $removed,
            purged: $purged,
            uidValidityChanged: $changed,
        );
    }

    /**
     * UID copiés qui ne sont plus dans INBOX (supprimés ou déplacés dans la boîte).
     *
     * @return list<int>
     */
    private function missingLocalUids(ClubMailbox $mailbox, ImapSession $session, int $uidValidity): array
    {
        $local = $mailbox->messages()->where('uid_validity', $uidValidity)->pluck('uid')->map(fn ($u) => (int) $u)->all();
        if ($local === []) {
            return [];
        }

        $onServer = array_flip($session->searchUids(min($local)));

        return array_values(array_filter($local, fn (int $uid) => ! isset($onServer[$uid])));
    }

    private function purgeQuery(ClubMailbox $mailbox)
    {
        $days = $this->config('retention_days', 90);
        if ($days <= 0) {
            return null;
        }

        return $mailbox->messages()->where('received_at', '<', now()->subDays($days));
    }

    /**
     * @param  array<string, array<string, mixed>>  $previousByMessageId  e-mails d'avant un changement d'UIDVALIDITY
     */
    private function store(ClubMailbox $mailbox, int $uidValidity, ImapFetchedMessage $message, array $previousByMessageId, bool $notify): void
    {
        $max = max(10_000, $this->config('body_max_bytes', 1_000_000));
        [$html, $htmlCut] = $this->cut($message->html, $max);
        [$text, $textCut] = $this->cut($message->text, $max);
        $html = $this->sanitizer->sanitize($html);

        $messageId = $this->limit($message->messageId, 500);

        $row = ClubMailboxMessage::query()->firstOrNew([
            'club_mailbox_id' => $mailbox->id,
            'uid_validity' => $uidValidity,
            'uid' => $message->uid,
        ]);

        $row->fill([
            'club_id' => $mailbox->club_id,
            'folder' => 'INBOX',
            'message_id' => $messageId,
            'subject' => $this->limit($message->subject, 500),
            'from_email' => $this->limit($message->from?->email, 320),
            'from_name' => $this->limit($message->from?->name, 255),
            'to_addresses' => $this->addresses($message->to),
            'cc_addresses' => $this->addresses($message->cc),
            'received_at' => $this->receivedAt($message->date),
            'snippet' => $this->snippet($text, $html),
            'body_text' => $text,
            'body_html' => $html,
            'body_truncated' => $htmlCut || $textCut,
            'attachments' => array_map(fn (ImapAttachmentInfo $a) => [
                'part' => $a->part,
                'name' => $a->name,
                'type' => $a->contentType,
                'size' => $a->size,
            ], $message->attachments),
            'size' => $message->size,
            'reply_to_addresses' => $message->replyTo === [] ? null : $this->addresses($message->replyTo),
            'references_header' => $this->limit($message->references, 4000),
        ]);

        // État « lu » local : à la première copie, celui de la boîte ; ensuite, celui d'activibe.
        $isNew = ! $row->exists;
        $previous = ($messageId !== null && isset($previousByMessageId[$messageId])) ? $previousByMessageId[$messageId] : null;
        if ($isNew) {
            if ($previous !== null) {
                $row->forceFill(array_intersect_key($previous, array_flip(array_merge(['read_at', 'read_by_user_id'], ClubMailboxMessage::WORKFLOW_FIELDS))));
            } else {
                $row->read_at = $message->seen ? now() : null;
            }
        }

        $row->save();

        if ($isNew && $notify && $previous === null && $row->read_at === null && $this->isRecent($mailbox, $row->received_at)) {
            $this->notifiable[] = (int) $row->id;
        }
    }

    /**
     * Arrivé depuis la connexion de la boîte (marge d'une heure pour l'horloge de
     * l'expéditeur) et depuis moins d'un jour : les e-mails plus anciens de la copie
     * initiale, étalée sur plusieurs passages, ne sont pas signalés comme nouveaux.
     */
    private function isRecent(ClubMailbox $mailbox, ?CarbonInterface $receivedAt): bool
    {
        if ($receivedAt === null) {
            return false;
        }
        $threshold = now()->subDay();
        if ($mailbox->connected_at !== null && $mailbox->connected_at->copy()->subHour()->greaterThan($threshold)) {
            $threshold = $mailbox->connected_at->copy()->subHour();
        }

        return $receivedAt->greaterThanOrEqualTo($threshold);
    }

    /**
     * @param  list<ImapAddress>  $addresses
     * @return list<array{email: string, name: ?string}>
     */
    private function addresses(array $addresses): array
    {
        return array_map(fn (ImapAddress $a) => [
            'email' => (string) $this->limit($a->email, 320),
            'name' => $this->limit($a->name, 255),
        ], array_slice($addresses, 0, 50));
    }

    private function receivedAt(?CarbonInterface $date): Carbon
    {
        $now = now();
        if ($date === null || $date->greaterThan($now->copy()->addDay())) {
            return $now;
        }

        // Eloquent écrit la date telle quelle : on la ramène dans le fuseau de l'application.
        return Carbon::instance($date)->setTimezone(config('app.timezone'));
    }

    private function snippet(?string $text, ?string $html): ?string
    {
        $source = $text ?? ($html !== null ? html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/tr)\b[^>]*>/i', ' ', $html) ?? ''), ENT_QUOTES | ENT_HTML5) : null);
        if ($source === null) {
            return null;
        }

        $flat = trim(preg_replace('/\s+/u', ' ', $source) ?? '');

        return $flat === '' ? null : mb_substr($flat, 0, 255);
    }

    /** @return array{0: ?string, 1: bool} */
    private function cut(?string $value, int $max): array
    {
        if ($value === null || strlen($value) <= $max) {
            return [$value, false];
        }

        return [mb_strcut($value, 0, $max, 'UTF-8'), true];
    }

    private function limit(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function stillConnected(ClubMailbox $mailbox): bool
    {
        return ClubMailbox::query()->whereKey($mailbox->id)->exists();
    }

    private function config(string $key, int $default): int
    {
        return (int) config('bookyourcoach.mailbox.'.$key, $default);
    }
}
