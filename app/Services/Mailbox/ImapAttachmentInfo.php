<?php

namespace App\Services\Mailbox;

/**
 * Pièce jointe listée à la synchro : son contenu reste dans la boîte et n'est lu
 * qu'à la demande, par son numéro de partie MIME (« 2 », « 1.2 »…).
 */
final class ImapAttachmentInfo
{
    public function __construct(
        public readonly string $part,
        public readonly string $name,
        public readonly string $contentType,
        public readonly ?int $size = null,
    ) {}
}
