<?php

namespace App\Http\Resources;

use App\Models\ClubMailboxMessage;
use App\Services\Mailbox\MailHtmlSanitizer;
use Illuminate\Http\Request;

/**
 * E-mail ouvert : en-têtes, corps (HTML assaini de nouveau à la lecture, défense en
 * profondeur) et pièces jointes listées, téléchargeables à la demande par leur rang.
 *
 * @mixin ClubMailboxMessage
 */
class ClubMailboxMessageResource extends ClubMailboxMessageSummaryResource
{
    public function toArray(Request $request): array
    {
        $html = app(MailHtmlSanitizer::class)->sanitize($this->body_html);

        return parent::toArray($request) + [
            'to' => $this->to_addresses ?? [],
            'cc' => $this->cc_addresses ?? [],
            'html' => $html,
            'text' => $html === null ? $this->body_text : null,
            'has_remote_images' => MailHtmlSanitizer::hasRemoteImages($html),
            'body_truncated' => (bool) $this->body_truncated,
            'attachments' => array_values(array_map(fn (array $a, int $index) => [
                'index' => $index,
                'name' => (string) ($a['name'] ?? 'piece-jointe'),
                'type' => (string) ($a['type'] ?? 'application/octet-stream'),
                'size' => isset($a['size']) ? (int) $a['size'] : null,
            ], $this->attachments ?? [], array_keys($this->attachments ?? []))),
        ];
    }
}
