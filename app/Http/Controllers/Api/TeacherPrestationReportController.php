<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClubPayrollReportSend;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Espace enseignant : rapports de prestations reçus des clubs, et téléchargement du fichier exact
 * qui a été envoyé. Strictement limité aux envois réussis de l'enseignant connecté.
 */
class TeacherPrestationReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $teacherId = $request->user()?->teacher?->id;
        if (! $teacherId) {
            return response()->json(['success' => false, 'message' => 'Profil enseignant introuvable'], 404);
        }

        $rows = ClubPayrollReportSend::query()
            ->where('teacher_id', $teacherId)
            ->where('status', ClubPayrollReportSend::STATUS_SENT)
            ->whereNotNull('file_content')
            ->with('club:id,name')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('sent_at')
            ->limit(100)
            ->get()
            ->map(fn (ClubPayrollReportSend $send) => [
                'id' => $send->id,
                'club_name' => $send->club?->name,
                'year' => $send->year,
                'month' => $send->month,
                'version' => $send->version,
                'deadline' => $send->deadline?->toDateString(),
                'total_a_payer' => $send->total_a_payer !== null ? round((float) $send->total_a_payer, 2) : null,
                'file_name' => $send->file_name,
                'sent_at' => $send->sent_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function download(Request $request, int $id): Response
    {
        $teacherId = $request->user()?->teacher?->id;
        $send = $teacherId
            ? ClubPayrollReportSend::query()
                ->whereKey($id)
                ->where('teacher_id', $teacherId)
                ->where('status', ClubPayrollReportSend::STATUS_SENT)
                ->whereNotNull('file_content')
                ->first()
            : null;

        if (! $send) {
            return response()->json(['success' => false, 'message' => 'Rapport introuvable'], 404);
        }

        $binary = (string) base64_decode((string) $send->file_content, true);

        return response($binary, 200, [
            'Content-Type' => ClubPayrollPrestationReportController::XLSX_MIME,
            'Content-Disposition' => 'attachment; filename="'.($send->file_name ?: 'prestations.xlsx').'"',
            'Content-Length' => (string) strlen($binary),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
