<?php

namespace App\Http\Resources;

use App\Models\ClubMailboxMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de la boîte de réception (sans corps), avec le métier d'activibe (lot 2).
 *
 * @mixin ClubMailboxMessage
 */
class ClubMailboxMessageSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $student = $this->relationLoaded('student') ? $this->student : null;
        $lesson = $this->relationLoaded('lesson') ? $this->lesson : null;
        $assignee = $this->relationLoaded('assignee') ? $this->assignee : null;

        return [
            'id' => $this->id,
            'from' => $this->from_email ? ['email' => $this->from_email, 'name' => $this->from_name] : null,
            'subject' => $this->subject,
            'snippet' => $this->snippet,
            'received_at' => $this->received_at?->toIso8601String(),
            'read' => $this->read_at !== null,
            'has_attachments' => ! empty($this->attachments),
            'status' => $this->status ?: ClubMailboxMessage::STATUS_TODO,
            'status_label' => ClubMailboxMessage::STATUS_LABELS[$this->status ?: ClubMailboxMessage::STATUS_TODO] ?? $this->status,
            'assigned_user' => $assignee ? ['id' => $assignee->id, 'name' => $assignee->name] : null,
            'has_note' => $this->note !== null && $this->note !== '',
            'student' => $student ? ['id' => $student->id, 'name' => $student->name] : null,
            'lesson' => $lesson ? ['id' => $lesson->id, 'start_time' => $lesson->start_time?->toIso8601String()] : null,
            'answered' => $this->answered_at !== null,
        ];
    }
}
