<?php

namespace App\Http\Resources;

use App\Models\ClubMailboxMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de la boîte de réception (sans corps).
 *
 * @mixin ClubMailboxMessage
 */
class ClubMailboxMessageSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from' => $this->from_email ? ['email' => $this->from_email, 'name' => $this->from_name] : null,
            'subject' => $this->subject,
            'snippet' => $this->snippet,
            'received_at' => $this->received_at?->toIso8601String(),
            'read' => $this->read_at !== null,
            'has_attachments' => ! empty($this->attachments),
        ];
    }
}
