<?php

namespace App\Http\Resources;

use App\Models\ClubMailbox;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Boîte commune du club telle que ses responsables la voient : réglages et état,
 * jamais le mot de passe.
 *
 * @mixin ClubMailbox
 */
class ClubMailboxResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email_address' => $this->email_address,
            'imap_host' => $this->imap_host,
            'imap_port' => $this->imap_port,
            'username' => $this->username,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                ClubMailbox::STATUS_CONNECTED => 'Connectée',
                ClubMailbox::STATUS_ERROR => 'Erreur',
                default => 'Jamais synchronisée',
            },
            'last_error' => $this->status === ClubMailbox::STATUS_ERROR ? $this->last_error : null,
            'last_error_at' => $this->last_error_at?->toIso8601String(),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'connected_at' => $this->connected_at?->toIso8601String(),
            // Lot 3 : envoi par le serveur du même fournisseur, signature du club.
            'can_send' => $this->resource->smtpCredentials() !== null,
            'smtp_host' => $this->resource->smtpCredentials()?->host,
            'signature_html' => $this->signature_html,
            // Lot 4 : dossiers reconnus dans la boîte (après la première action ou le premier envoi).
            'folders' => [
                'sent' => $this->sent_folder,
                'trash' => $this->trash_folder,
                'archive' => $this->archive_folder,
            ],
            'messages_count' => $this->whenCounted('messages'),
            'unread_count' => $this->when(isset($this->unread_count), fn () => (int) $this->unread_count),
        ];
    }
}
