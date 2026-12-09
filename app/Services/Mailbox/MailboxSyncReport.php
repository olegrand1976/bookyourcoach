<?php

namespace App\Services\Mailbox;

/**
 * Compte rendu d'un passage de synchro (aucune donnée d'e-mail, seulement des nombres).
 */
final class MailboxSyncReport
{
    public const OK = 'ok';

    public const LOCKED = 'locked';

    public const ERROR = 'error';

    public function __construct(
        public readonly string $outcome,
        public readonly int $fetched = 0,
        public readonly int $pending = 0,
        public readonly int $removed = 0,
        public readonly int $purged = 0,
        public readonly bool $uidValidityChanged = false,
        public readonly ?string $error = null,
        public readonly bool $dryRun = false,
    ) {}

    public static function locked(): self
    {
        return new self(self::LOCKED);
    }

    public static function failed(string $error, bool $dryRun = false): self
    {
        return new self(self::ERROR, error: $error, dryRun: $dryRun);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'fetched' => $this->fetched,
            'pending' => $this->pending,
            'removed' => $this->removed,
            'purged' => $this->purged,
            'uid_validity_changed' => $this->uidValidityChanged,
            'error' => $this->error,
            'dry_run' => $this->dryRun,
        ];
    }
}
