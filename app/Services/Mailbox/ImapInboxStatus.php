<?php

namespace App\Services\Mailbox;

final class ImapInboxStatus
{
    public function __construct(
        public readonly int $uidValidity,
        public readonly ?int $uidNext = null,
        public readonly ?int $messages = null,
    ) {}
}
