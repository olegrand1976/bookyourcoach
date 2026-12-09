<?php

namespace App\Services\Mailbox;

use Carbon\CarbonInterface;

/**
 * E-mail lu dans la boîte (en-têtes, corps texte et HTML bruts, pièces listées).
 */
final class ImapFetchedMessage
{
    /**
     * @param  list<ImapAddress>  $to
     * @param  list<ImapAddress>  $cc
     * @param  list<ImapAttachmentInfo>  $attachments
     * @param  list<ImapAddress>  $replyTo
     */
    public function __construct(
        public readonly int $uid,
        public readonly ?string $messageId,
        public readonly ?string $subject,
        public readonly ?ImapAddress $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly ?CarbonInterface $date,
        public readonly ?string $text,
        public readonly ?string $html,
        public readonly array $attachments,
        public readonly bool $seen = false,
        public readonly ?int $size = null,
        public readonly array $replyTo = [],
        public readonly ?string $references = null,
    ) {}
}
