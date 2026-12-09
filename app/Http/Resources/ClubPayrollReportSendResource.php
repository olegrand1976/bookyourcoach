<?php

namespace App\Http\Resources;

use App\Models\ClubPayrollReportSend;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Envoi d'un rapport de prestations (journal), sans le fichier.
 *
 * @mixin ClubPayrollReportSend
 */
class ClubPayrollReportSendResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_id' => $this->teacher_id,
            'year' => $this->year,
            'month' => $this->month,
            'version' => $this->version,
            'status' => $this->status,
            'recipient_email' => $this->recipient_email,
            'deadline' => $this->deadline?->toDateString(),
            'total_a_payer' => $this->total_a_payer !== null ? round((float) $this->total_a_payer, 2) : null,
            'file_name' => $this->file_name,
            'error_message' => $this->error_message,
            'sent_by_name' => $this->sent_by_name,
            'created_at' => $this->created_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
        ];
    }
}
