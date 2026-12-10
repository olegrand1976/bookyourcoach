<?php

namespace App\Http\Resources;

use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxSentMessage;
use App\Services\Mailbox\MailHtmlSanitizer;
use Illuminate\Http\Request;

/**
 * E-mail ouvert : en-têtes, corps (HTML assaini de nouveau à la lecture, défense en
 * profondeur), pièces jointes listées (téléchargeables à la demande par leur rang), métier
 * (note, rattachements) et envois faits depuis activibe en réponse.
 *
 * @mixin ClubMailboxMessage
 */
class ClubMailboxMessageResource extends ClubMailboxMessageSummaryResource
{
    public function toArray(Request $request): array
    {
        $html = app(MailHtmlSanitizer::class)->sanitize($this->body_html);
        $lesson = $this->relationLoaded('lesson') ? $this->lesson : null;

        return array_merge(parent::toArray($request), [
            'to' => $this->to_addresses ?? [],
            'cc' => $this->cc_addresses ?? [],
            'reply_to' => $this->reply_to_addresses ?? [],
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
            'note' => $this->note,
            'note_updated_at' => $this->note_updated_at?->toIso8601String(),
            'status_changed_at' => $this->status_changed_at?->toIso8601String(),
            'answered_at' => $this->answered_at?->toIso8601String(),
            'lesson' => $lesson ? [
                'id' => $lesson->id,
                'start_time' => $lesson->start_time?->toIso8601String(),
                'label' => ClubMailboxLessonResource::label($lesson),
            ] : null,
            'sent' => $this->relationLoaded('sentMessages')
                ? $this->sentMessages->sortByDesc('sent_at')->values()->map(fn (ClubMailboxSentMessage $s) => (new ClubMailboxSentMessageResource($s))->resolve($request))->all()
                : [],
        ]);
    }
}
