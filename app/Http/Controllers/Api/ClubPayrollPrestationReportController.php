<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendTeacherPrestationReportsRequest;
use App\Http\Resources\ClubPayrollReportSendResource;
use App\Jobs\SendTeacherPrestationReportJob;
use App\Models\Club;
use App\Models\ClubPayrollReportSend;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ClubPayrollSnapshotService;
use App\Services\CommissionCalculationService;
use App\Services\TeacherPrestationReportService;
use App\Services\TeacherPrestationReportXlsx;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rapports de prestations à contrôler, par enseignant et par mois (écran « Paie » du club) :
 * liste des enseignants du mois avec l'état des envois, téléchargement du fichier xlsx d'un
 * enseignant ou de tous (zip), envoi par e-mail (file de messages) avec journal.
 *
 * Réservé à l'admin du club (club_user.is_admin) ; tout est filtré par club_id. Même source que
 * l'écran : instantané pour un mois validé, rapport du jour sinon.
 */
class ClubPayrollPrestationReportController extends Controller
{
    public const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private readonly TeacherPrestationReportService $reports,
        private readonly TeacherPrestationReportXlsx $xlsx,
        private readonly ClubPayrollSnapshotService $snapshots,
    ) {}

    /**
     * Enseignants du mois, adresse e-mail (valide ou non) et derniers envois.
     */
    public function index(Request $request, int $year, int $month): JsonResponse
    {
        if ($error = $this->guard($request, $year, $month)) {
            return $error;
        }
        $clubId = $this->clubId($request);

        $teachers = $this->reports->teachersOfMonth($clubId, $year, $month);
        $emails = $this->teacherEmails(array_column($teachers, 'teacher_id'));
        $sends = ClubPayrollReportSend::forClub($clubId)
            ->forPeriod($year, $month)
            ->orderByDesc('id')
            ->get()
            ->groupBy('teacher_id');

        $rows = array_map(function (array $teacher) use ($emails, $sends) {
            $email = $emails[$teacher['teacher_id']] ?? null;
            $teacherSends = $sends->get($teacher['teacher_id'], collect());

            return $teacher + [
                'email' => $email,
                'email_valid' => $this->validEmail($email),
                'sends_count' => $teacherSends->count(),
                'last_send' => $teacherSends->isNotEmpty()
                    ? (new ClubPayrollReportSendResource($teacherSends->first()))->resolve()
                    : null,
                'last_sent' => ($lastSent = $teacherSends->firstWhere('status', ClubPayrollReportSend::STATUS_SENT))
                    ? (new ClubPayrollReportSendResource($lastSent))->resolve()
                    : null,
            ];
        }, $teachers);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $this->period($year, $month),
                'version' => $this->snapshots->isValidated($clubId, $year, $month)
                    ? TeacherPrestationReportService::STATUS_VALIDATED
                    : TeacherPrestationReportService::STATUS_PROVISIONAL,
                'is_current_month' => $this->isCurrentMonth($year, $month),
                'teachers' => $rows,
            ],
        ]);
    }

    /**
     * Fichier xlsx d'un enseignant du mois.
     */
    public function download(Request $request, int $year, int $month, int $teacherId): Response
    {
        if ($error = $this->guard($request, $year, $month)) {
            return $error;
        }

        $data = $this->reports->forTeacher($this->clubId($request), $year, $month, $teacherId);
        if ($data === null) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune prestation de cet enseignant ce mois-ci dans votre club.',
            ], 404);
        }

        return $this->xlsxResponse($this->xlsx->render($data), TeacherPrestationReportService::fileName($data));
    }

    /**
     * Fichiers de tous les enseignants du mois, dans une archive zip.
     */
    public function downloadAll(Request $request, int $year, int $month): Response
    {
        if ($error = $this->guard($request, $year, $month)) {
            return $error;
        }
        $clubId = $this->clubId($request);

        $all = $this->reports->forClub($clubId, $year, $month);
        if ($all === []) {
            return response()->json(['success' => false, 'message' => 'Aucune prestation ce mois-ci.'], 404);
        }

        $path = tempnam(sys_get_temp_dir(), 'prestations_zip_');
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            @unlink($path);

            return response()->json(['success' => false, 'message' => 'Archive impossible à créer.'], 500);
        }
        $names = [];
        foreach ($all as $data) {
            $name = TeacherPrestationReportService::fileName($data);
            // Deux enseignants homonymes : le second fichier porte son identifiant.
            if (isset($names[$name])) {
                $name = str_replace('.xlsx', '_'.$data['teacher']['id'].'.xlsx', $name);
            }
            $names[$name] = true;
            $zip->addFromString($name, $this->xlsx->render($data));
        }
        $zip->close();

        $club = Club::query()->whereKey($clubId)->value('name');
        $zipName = sprintf('prestations_%04d-%02d_%s.zip', $year, $month, Str::slug((string) $club) ?: 'club');

        return response()->download($path, $zipName, ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    /**
     * Envoi par e-mail aux enseignants choisis (tous ceux du mois par défaut). Les enseignants sans
     * adresse valide sont écartés et renvoyés dans « skipped ». Chaque envoi part par la file de
     * messages et reste au journal ; un renvoi crée un nouvel envoi.
     */
    public function send(SendTeacherPrestationReportsRequest $request, int $year, int $month): JsonResponse
    {
        if ($error = $this->guard($request, $year, $month)) {
            return $error;
        }
        $clubId = $this->clubId($request);

        $teachers = collect($this->reports->teachersOfMonth($clubId, $year, $month))->keyBy('teacher_id');
        $requested = collect($request->validated('teacher_ids') ?? [])->map(fn ($id) => (int) $id);
        if ($requested->isNotEmpty()) {
            $unknown = $requested->reject(fn (int $id) => $teachers->has($id))->values();
            if ($unknown->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Certains enseignants n\'ont aucune prestation ce mois-ci dans votre club.',
                    'data' => ['unknown_teacher_ids' => $unknown->all()],
                ], 422);
            }
            $teachers = $teachers->only($requested->all());
        }
        if ($teachers->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Aucun enseignant à qui envoyer ce mois-ci.'], 422);
        }

        $emails = $this->teacherEmails($teachers->keys()->all());
        $version = $this->snapshots->isValidated($clubId, $year, $month)
            ? TeacherPrestationReportService::STATUS_VALIDATED
            : TeacherPrestationReportService::STATUS_PROVISIONAL;
        $user = $request->user();
        $deadline = $request->validated('deadline');

        $skipped = [];
        $created = [];
        foreach ($teachers as $teacherId => $teacher) {
            $email = $emails[$teacherId] ?? null;
            if (! $this->validEmail($email)) {
                $skipped[] = [
                    'teacher_id' => (int) $teacherId,
                    'name' => $teacher['name'],
                    'reason' => 'Adresse e-mail absente ou invalide',
                ];

                continue;
            }
            $created[] = ClubPayrollReportSend::create([
                'club_id' => $clubId,
                'teacher_id' => (int) $teacherId,
                'year' => $year,
                'month' => $month,
                'version' => $version,
                'recipient_email' => trim((string) $email),
                'deadline' => $deadline,
                'status' => ClubPayrollReportSend::STATUS_PENDING,
                'sent_by_user_id' => $user?->id,
                'sent_by_name' => $user ? $this->displayName($user) : null,
            ]);
        }

        foreach ($created as $send) {
            SendTeacherPrestationReportJob::dispatch($send->id);
        }

        Log::info('Paie club : envoi des rapports de prestations demandé', [
            'club_id' => $clubId,
            'year' => $year,
            'month' => $month,
            'user_id' => $user?->id,
            'version' => $version,
            'queued' => count($created),
            'skipped' => count($skipped),
        ]);

        // File « sync » (production actuelle, tests) : les envois sont déjà faits ; sinon « pending ».
        $fresh = ClubPayrollReportSend::query()
            ->forClub($clubId)
            ->whereIn('id', array_map(fn ($s) => $s->id, $created))
            ->get();

        return response()->json([
            'success' => true,
            'message' => count($created).' rapport(s) envoyé(s) ou en cours d\'envoi'
                .($skipped !== [] ? ', '.count($skipped).' enseignant(s) sans adresse e-mail valide' : ''),
            'data' => [
                'version' => $version,
                'sends' => ClubPayrollReportSendResource::collection($fresh)->resolve(),
                'skipped' => $skipped,
            ],
        ]);
    }

    private function guard(Request $request, int $year, int $month): ?JsonResponse
    {
        if (! $this->clubId($request)) {
            return response()->json(['success' => false, 'message' => 'Aucun club associé à cet utilisateur'], 403);
        }
        if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
            return response()->json(['success' => false, 'message' => 'Période invalide'], 422);
        }
        if (CommissionCalculationService::isPayrollPeriodInFuture($year, $month)) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de produire un rapport pour une période future',
            ], 422);
        }

        return null;
    }

    /** Club dont l'utilisateur est administrateur (même règle que l'écran « Paie »). */
    private function clubId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user || $user->role !== 'club') {
            return null;
        }

        $clubId = DB::table('club_user')
            ->where('user_id', $user->id)
            ->where('is_admin', true)
            ->value('club_id');

        return $clubId ? (int) $clubId : null;
    }

    /**
     * @param  list<int>  $teacherIds
     * @return array<int, ?string>
     */
    private function teacherEmails(array $teacherIds): array
    {
        return Teacher::query()
            ->whereIn('id', $teacherIds)
            ->with('user:id,email')
            ->get(['id', 'user_id'])
            ->mapWithKeys(fn (Teacher $t) => [(int) $t->id => $t->user?->email])
            ->all();
    }

    private function validEmail(?string $email): bool
    {
        return $email !== null && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    private function period(int $year, int $month): array
    {
        return [
            'year' => $year,
            'month' => $month,
            'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
        ];
    }

    private function isCurrentMonth(int $year, int $month): bool
    {
        $now = Carbon::now((string) config('app.timezone'));

        return $year === (int) $now->year && $month === (int) $now->month;
    }

    private function displayName(User $user): string
    {
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : (string) ($user->name ?? 'Utilisateur #'.$user->id);
    }

    private function xlsxResponse(string $binary, string $fileName): Response
    {
        return response($binary, 200, [
            'Content-Type' => self::XLSX_MIME,
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Content-Length' => (string) strlen($binary),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
