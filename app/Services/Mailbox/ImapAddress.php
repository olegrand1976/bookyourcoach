<?php

namespace App\Services\Mailbox;

final class ImapAddress
{
    public function __construct(
        public readonly string $email,
        public readonly ?string $name = null,
    ) {}

    /** @return array{email: string, name: ?string} */
    public function toArray(): array
    {
        return ['email' => $this->email, 'name' => $this->name ?: null];
    }
}
