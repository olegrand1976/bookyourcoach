<?php

namespace App\Jobs;

use App\Mail\TeacherPrestationReportMail;
use App\Models\ClubPayrollReportSend;
use App\Services\TeacherPrestationReportService;
use App\Services\TeacherPrestationReportXlsx;
use App\Support\FrontendUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Génère le rapport de prestations d'un enseignant et l'envoie par e-mail (file de messages Laravel).
 *
 * Le fichier est produit au moment de l'envoi, depuis la même source que l'écran « Paie » (instantané
 * si le mois est validé), puis conservé dans le journal : l'enseignant retrouve dans son espace le
 * fichier exact qu'il a reçu. Un échec est noté dans le journal sans nouvelle tentative automatique :
 * le club renvoie depuis l'écran.
 */
class SendTeacherPrestationReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $sendId) {}

    public function handle(TeacherPrestationReportService $reports, TeacherPrestationReportXlsx $xlsx): void
    {
        $send = ClubPayrollReportSend::query()
            ->whereKey($this->sendId)
            ->where('status', ClubPayrollReportSend::STATUS_PENDING)
            ->first();
        if (! $send) {
            return;
        }

        try {
            $data = $reports->forTeacher($send->club_id, $send->year, $send->month, $send->teacher_id);
            if ($data === null) {
                $this->markFailed($send, 'Aucune prestation payée ce mois-ci pour cet enseignant.');

                return;
            }

            $binary = $xlsx->render($data, $send->deadline);
            $fileName = TeacherPrestationReportService::fileName($data);
            $send->forceFill([
                'version' => $data['status'],
                'club_payroll_snapshot_id' => $data['snapshot_id'],
                'total_a_payer' => $data['totals']['total_a_payer'],
                'file_name' => $fileName,
                'file_content' => base64_encode($binary),
                'generated_at' => $data['generated_at'],
            ])->save();

            Mail::to($send->recipient_email)->send(new TeacherPrestationReportMail(
                clubName: $data['club']['name'],
                teacherName: $data['teacher']['name'],
                periodLabel: $data['period']['label'],
                validated: $data['status'] === TeacherPrestationReportService::STATUS_VALIDATED,
                currentMonth: $data['is_current_month'],
                validatedAtLabel: $data['validated_at']?->format('d/m/Y'),
                deadlineLabel: $send->deadline?->format('d/m/Y'),
                totals: $data['totals'],
                fileName: $fileName,
                fileBinary: $binary,
                clubEmail: $data['club']['email'],
                teacherSpaceUrl: FrontendUrl::login('/teacher/earnings'),
            ));

            $send->forceFill(['status' => ClubPayrollReportSend::STATUS_SENT, 'sent_at' => now(), 'error_message' => null])->save();

            Log::info('Paie club : rapport de prestations envoyé', [
                'send_id' => $send->id,
                'club_id' => $send->club_id,
                'teacher_id' => $send->teacher_id,
                'year' => $send->year,
                'month' => $send->month,
                'version' => $data['status'],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Paie club : échec d\'envoi du rapport de prestations', [
                'send_id' => $send->id,
                'club_id' => $send->club_id,
                'teacher_id' => $send->teacher_id,
                'error' => $e->getMessage(),
            ]);
            $this->markFailed($send, 'Envoi impossible : '.mb_substr($e->getMessage(), 0, 500));
        }
    }

    private function markFailed(ClubPayrollReportSend $send, string $message): void
    {
        $send->forceFill(['status' => ClubPayrollReportSend::STATUS_FAILED, 'error_message' => $message])->save();
    }
}
