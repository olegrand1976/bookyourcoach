<?php

namespace App\Http\Resources;

use App\Models\ClubMailboxSentMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne du journal des envois (qui, quand, à qui, sujet).
 *
 * @mixin ClubMailboxSentMessage
 */
class ClubMailboxSentMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'kind_label' => ClubMailboxSentMessage::KIND_LABELS[$this->kind] ?? $this->kind,
            'source_message_id' => $this->source_message_id,
            'subject' => $this->subject,
            'to' => $this->to_addresses ?? [],
            'cc' => $this->cc_addresses ?? [],
            'attachments_count' => (int) $this->attachments_count,
            'copied_to_sent' => (bool) $this->copied_to_sent,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'sent_by' => $user ? ['id' => $user->id, 'name' => $user->name] : null,
        ];
    }
}
