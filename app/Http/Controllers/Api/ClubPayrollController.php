<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnvalidateClubPayrollMonthRequest;
use App\Http\Requests\ValidateClubPayrollMonthRequest;
use App\Http\Resources\ClubPayrollSnapshotResource;
use App\Models\ClubPayrollSnapshot;
use App\Models\SubscriptionInstance;
use App\Services\ClubPayrollReportService;
use App\Services\ClubPayrollSnapshotService;
use App\Services\CommissionCalculationService;
use App\Services\SensitiveActionConfirmation;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Contrôleur pour la gestion des rapports de paie pour les clubs
 *
 * Permet aux clubs de :
 * - Générer des rapports de paie mensuels pour leurs enseignants
 * - Consulter les rapports existants
 * - Exporter les rapports en JSON ou CSV
 * - Valider un mois terminé (Q378 = b) : le rapport est figé en base et relu tel quel ensuite,
 *   comparer l'instantané au calcul du jour, dévalider (motif, historique conservé)
 */
class ClubPayrollController extends Controller
{
    protected $commissionCalculationService;

    public function __construct(
        CommissionCalculationService $commissionCalculationService,
        private readonly ClubPayrollReportService $reportService,
        private readonly ClubPayrollSnapshotService $snapshots,
        private readonly SensitiveActionConfirmation $confirmation,
    ) {
        $this->commissionCalculationService = $commissionCalculationService;
    }

    /**
     * Résumé de la validation du mois (badge « Validé le … par … »), ou null.
     */
    private function validationSummary(?ClubPayrollSnapshot $snapshot): ?array
    {
        return $snapshot ? (new ClubPayrollSnapshotResource($snapshot))->resolve() : null;
    }

    private function invalidPeriod(int $year, int $month): ?JsonResponse
    {
        if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
            return response()->json([
                'success' => false,
                'message' => 'Période invalide',
            ], 422);
        }

        return null;
    }

    /**
     * Un mois validé est figé : toute écriture qui le toucherait est refusée.
     */
    private function monthValidatedResponse(int $year, int $month): JsonResponse
    {
        $label = Carbon::create($year, $month, 1)->locale('fr')->monthName.' '.$year;

        return response()->json([
            'success' => false,
            'message' => "Le mois de {$label} est validé : sa paie est figée. Dévalidez-le d'abord pour le modifier.",
            'data' => ['code' => 'PAYROLL_MONTH_VALIDATED', 'year' => $year, 'month' => $month],
        ], 409);
    }

    private function emptyTeacherPayments(int $year, int $month, int $teacherId): array
    {
        return [
            'teacher_id' => $teacherId,
            'period' => [
                'year' => $year,
                'month' => $month,
                'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
            ],
            'lessons' => [],
            'subscriptions' => [],
            'totals' => [
                'total_lessons' => 0.0,
                'total_subscriptions' => 0.0,
                'total_attente' => 0.0,
                'total_duree_attente_minutes' => 0,
                'total_commissions_dcl' => 0.0,
                'total_commissions_ndcl' => 0.0,
                'total_a_payer' => 0.0,
            ],
        ];
    }

    /**
     * Récupérer le club_id de l'utilisateur connecté
     */
    private function getClubId(Request $request): ?int
    {
        $user = $request->user();

        if (! $user || $user->role !== 'club') {
            return null;
        }

        $clubUser = DB::table('club_user')
            ->where('user_id', $user->id)
            ->where('is_admin', true)
            ->first();

        return $clubUser ? $clubUser->club_id : null;
    }

    /**
     * Bloque toute action paie sur un mois postérieur au mois civil en cours.
     */
    private function rejectPayrollPeriodInFuture(int $year, int $month): ?JsonResponse
    {
        if (! CommissionCalculationService::isPayrollPeriodInFuture($year, $month)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Impossible d\'afficher ou générer un rapport pour une période future',
        ], 422);
    }

    /**
     * Générer un rapport de paie pour une période donnée
     */
    public function generate(Request $request): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            $request->validate([
                'year' => 'required|integer|min:2020|max:2100',
                'month' => 'required|integer|min:1|max:12',
            ]);

            $year = (int) $request->input('year');
            $month = (int) $request->input('month');

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            // Mois validé : rien n'est recalculé ni réécrit, on renvoie l'instantané.
            $snapshot = $this->snapshots->current($clubId, $year, $month);
            if ($snapshot) {
                return response()->json([
                    'success' => true,
                    'message' => 'Mois validé : rapport figé à la validation, non recalculé',
                    'data' => [
                        'report' => $snapshot->payload['report'] ?? [],
                        'statistics' => $snapshot->statistics,
                        'period' => [
                            'year' => $year,
                            'month' => $month,
                            'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                        ],
                        'generated_at' => $snapshot->validated_at?->toDateTimeString(),
                        'source' => 'snapshot',
                        'validation' => $this->validationSummary($snapshot),
                    ],
                ], 200);
            }

            // Générer le rapport pour ce club uniquement
            $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);

            // Calculer les statistiques
            $stats = $this->calculateStats($report, $year, $month, $clubId);

            // Sauvegarder le rapport dans le storage (optionnel)
            $filename = "payroll_club_{$clubId}_{$year}_{$month}.json";
            Storage::put("payroll_reports/clubs/{$filename}", json_encode($report, JSON_PRETTY_PRINT));

            Log::info('Rapport de paie généré pour le club', [
                'club_id' => $clubId,
                'year' => $year,
                'month' => $month,
                'teachers_count' => count($report),
                'total_amount' => $stats['total_a_payer'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Rapport de paie généré avec succès',
                'data' => [
                    'report' => $report,
                    'statistics' => $stats,
                    'period' => [
                        'year' => $year,
                        'month' => $month,
                        'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    ],
                    'generated_at' => now()->toDateTimeString(),
                ],
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la génération du rapport de paie', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les rapports de paie disponibles pour le club
     */
    public function getReports(Request $request): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            $year = $request->input('year');
            $month = $request->input('month');

            $reports = [];

            // Si une période spécifique est demandée, générer/récupérer ce rapport
            if ($year && $month) {
                $year = (int) $year;
                $month = (int) $month;
                if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                    return $response;
                }

                $validated = $this->snapshots->currentSummaries($clubId);
                $reports[] = $this->reportListItem($clubId, $year, $month, $validated->get($year.'-'.$month));
            } else {
                // Sinon, déterminer les périodes disponibles à partir des données en base ET des rapports générés
                // 1. Obtenir les périodes avec des cours
                $availablePeriods = $this->commissionCalculationService->getAvailableReportPeriods($clubId);

                // 2. Obtenir aussi les périodes des rapports générés dans le storage (même sans cours)
                $files = Storage::files('payroll_reports/clubs');
                $generatedPeriods = [];

                foreach ($files as $file) {
                    if (preg_match('/payroll_club_'.$clubId.'_(\d{4})_(\d{1,2})\.json/', $file, $matches)) {
                        $fileYear = (int) $matches[1];
                        $fileMonth = (int) $matches[2];
                        $key = $fileYear.'-'.$fileMonth;

                        // Vérifier si cette période n'est pas déjà dans availablePeriods
                        $exists = false;
                        foreach ($availablePeriods as $period) {
                            if ($period['year'] === $fileYear && $period['month'] === $fileMonth) {
                                $exists = true;
                                break;
                            }
                        }

                        if (! $exists && ! CommissionCalculationService::isPayrollPeriodInFuture($fileYear, $fileMonth)) {
                            $generatedPeriods[$key] = [
                                'year' => $fileYear,
                                'month' => $fileMonth,
                            ];
                        }
                    }
                }

                // Combiner les deux listes
                $allPeriods = array_merge($availablePeriods, array_values($generatedPeriods));

                // 3. Mois validés (instantané en base), même si plus aucun cours ne les rattache
                $validated = $this->snapshots->currentSummaries($clubId);
                $known = [];
                foreach ($allPeriods as $period) {
                    $known[(int) $period['year'].'-'.(int) $period['month']] = true;
                }
                foreach ($validated as $key => $snapshot) {
                    if (! isset($known[$key])) {
                        $allPeriods[] = ['year' => $snapshot->year, 'month' => $snapshot->month];
                    }
                }

                // Pour chaque période, régénérer le rapport avec les données actuelles
                foreach ($allPeriods as $period) {
                    $periodYear = (int) $period['year'];
                    $periodMonth = (int) $period['month'];

                    if (CommissionCalculationService::isPayrollPeriodInFuture($periodYear, $periodMonth)) {
                        continue;
                    }

                    // Mois validé : instantané ; sinon recalcul avec les données du jour (les fichiers
                    // JSON de « Générer » ne servent qu'à lister le mois, leur contenu n'est jamais relu).
                    $reports[] = $this->reportListItem(
                        $clubId,
                        $periodYear,
                        $periodMonth,
                        $validated->get($periodYear.'-'.$periodMonth)
                    );
                }

                // Trier par année et mois (plus récent en premier)
                usort($reports, function ($a, $b) {
                    if ($a['year'] === $b['year']) {
                        return $b['month'] - $a['month'];
                    }

                    return $b['year'] - $a['year'];
                });
            }

            return response()->json([
                'success' => true,
                'data' => $reports,
            ], 200);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des rapports', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des rapports',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Ligne de la liste des mois : depuis l'instantané si le mois est validé, sinon recalculée.
     */
    private function reportListItem(int $clubId, int $year, int $month, ?ClubPayrollSnapshot $snapshot): array
    {
        $base = [
            'year' => $year,
            'month' => $month,
            'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
            'validatable' => CommissionCalculationService::isPayrollPeriodValidatable($year, $month),
        ];

        if ($snapshot) {
            return $base + [
                'statistics' => $snapshot->statistics,
                'teachers_count' => $snapshot->teachers_count,
                'generated_at' => $snapshot->validated_at?->toDateTimeString(),
                'source' => 'snapshot',
                'validation' => $this->validationSummary($snapshot),
            ];
        }

        $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);

        return $base + [
            'statistics' => $this->calculateStats($report, $year, $month, $clubId),
            'teachers_count' => count($report),
            'generated_at' => now()->toDateTimeString(), // Toujours à jour car régénéré
            'source' => 'live',
            'validation' => null,
        ];
    }

    /**
     * Récupérer un rapport détaillé pour une période spécifique
     */
    public function getReportDetails(Request $request, int $year, int $month): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            // Valider les paramètres
            if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
                return response()->json([
                    'success' => false,
                    'message' => 'Période invalide',
                ], 422);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            $period = [
                'year' => $year,
                'month' => $month,
                'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
            ];
            $validationState = [
                'validatable' => CommissionCalculationService::isPayrollPeriodValidatable($year, $month),
                'validation_history' => ClubPayrollSnapshotResource::collection(
                    $this->snapshots->history($clubId, $year, $month)
                )->resolve(),
            ];

            // Mois validé : relu depuis l'instantané, jamais recalculé.
            $snapshot = $this->snapshots->current($clubId, $year, $month);
            if ($snapshot) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'report' => $snapshot->payload['report'] ?? [],
                        'statistics' => $snapshot->statistics,
                        'unassigned_subscriptions' => $snapshot->payload['unassigned_subscriptions'] ?? [],
                        'period' => $period,
                        'generated_at' => $snapshot->validated_at?->toDateTimeString(),
                        'source' => 'snapshot',
                        'validation' => $this->validationSummary($snapshot),
                    ] + $validationState,
                ], 200);
            }

            // Agrégats seuls : évite JSON énorme + timeout proxy (502) sur gros mois.
            // Les lignes jour par jour : GET .../reports/{year}/{month}/lines
            $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);
            $stats = $this->calculateStats($report, $year, $month, $clubId);

            return response()->json([
                'success' => true,
                'data' => [
                    'report' => $report,
                    'statistics' => $stats,
                    'unassigned_subscriptions' => $this->commissionCalculationService
                        ->unassignedSubscriptionPayments($year, $month, $clubId),
                    'period' => $period,
                    'generated_at' => now()->toDateTimeString(),
                    'source' => 'live',
                    'validation' => null,
                ] + $validationState,
            ], 200);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération du rapport détaillé', [
                'error' => $e->getMessage(),
                'year' => $year,
                'month' => $month,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du rapport',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Lignes de paie détaillées par enseignant (appel séparé pour limiter charge sur GET details).
     */
    public function getReportLines(Request $request, int $year, int $month): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
                return response()->json([
                    'success' => false,
                    'message' => 'Période invalide',
                ], 422);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            $snapshot = $this->snapshots->current($clubId, $year, $month);
            $linesByTeacher = $snapshot
                ? ($snapshot->payload['lines_by_teacher'] ?? [])
                : $this->commissionCalculationService->generatePayrollReportWithLines($year, $month, $clubId)['lines_by_teacher'];

            return response()->json([
                'success' => true,
                'data' => [
                    'lines_by_teacher' => $linesByTeacher,
                    'source' => $snapshot ? 'snapshot' : 'live',
                    'period' => [
                        'year' => $year,
                        'month' => $month,
                        'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    ],
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des lignes de paie club', [
                'error' => $e->getMessage(),
                'year' => $year,
                'month' => $month,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des lignes',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Exporter un rapport en CSV
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse|JsonResponse
     */
    public function exportCsv(Request $request, int $year, int $month)
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            // Valider les paramètres
            if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
                return response()->json([
                    'success' => false,
                    'message' => 'Période invalide',
                ], 422);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            // Mois validé : export de l'instantané, jamais recalculé.
            $snapshot = $this->snapshots->current($clubId, $year, $month);
            $report = $snapshot
                ? ($snapshot->payload['report'] ?? [])
                : $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);
            $monthName = Carbon::create($year, $month, 1)->locale('fr')->monthName;

            $filename = "rapport_paie_club_{$monthName}_{$year}.csv";

            // Ajouter BOM UTF-8 pour Excel
            $bom = "\xEF\xBB\xBF";

            return response()->streamDownload(function () use ($report, $bom) {
                $handle = fopen('php://output', 'w');

                // BOM UTF-8
                fwrite($handle, $bom);

                // En-têtes CSV
                fputcsv($handle, [
                    'ID Enseignant',
                    'Nom Enseignant',
                    'Minutes cours (cumul)',
                    'Heures cours (VH = Σ min ÷ 60)',
                    'Commissions DCL (€)',
                    'Commissions NDCL (€)',
                    'Total à Payer (€)',
                ], ';');

                // Données
                foreach ($report as $teacherId => $data) {
                    $dcl = $data['total_commissions_dcl'] ?? 0;
                    $ndcl = $data['total_commissions_ndcl'] ?? 0;
                    $vh = isset($data['total_heures_cours']) ? (float) $data['total_heures_cours'] : 0.0;
                    $minutes = (int) ($data['total_duree_cours_minutes'] ?? 0);

                    fputcsv($handle, [
                        $data['enseignant_id'],
                        $data['nom_enseignant'],
                        (string) $minutes,
                        number_format($vh, 2, ',', ' '),
                        number_format($dcl, 2, ',', ' '),
                        number_format($ndcl, 2, ',', ' '),
                        number_format($data['total_a_payer'], 2, ',', ' '),
                    ], ';');
                }

                fclose($handle);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);

        } catch (\Exception $e) {
            Log::error("Erreur lors de l'export CSV", [
                'error' => $e->getMessage(),
                'year' => $year,
                'month' => $month,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'export CSV',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les détails des paiements pour un enseignant dans une période
     * Inclut les cours individuels et les abonnements avec leurs détails
     */
    public function getTeacherPaymentsDetails(Request $request, int $year, int $month, int $teacherId): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            // Valider les paramètres
            if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
                return response()->json([
                    'success' => false,
                    'message' => 'Période invalide',
                ], 422);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            $snapshot = $this->snapshots->current($clubId, $year, $month);
            if ($snapshot) {
                // Mois validé : paiements tels qu'ils étaient à la validation, en lecture seule.
                $data = $snapshot->payload['payments_by_teacher'][$teacherId]
                    ?? $this->emptyTeacherPayments($year, $month, $teacherId);
            } else {
                $data = $this->reportService->teacherPayments($year, $month, $clubId, $teacherId);
            }

            return response()->json([
                'success' => true,
                'data' => $data + [
                    'read_only' => $snapshot !== null,
                    'validation' => $this->validationSummary($snapshot),
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des détails des paiements', [
                'error' => $e->getMessage(),
                'year' => $year,
                'month' => $month,
                'teacher_id' => $teacherId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des détails',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mettre à jour les paiements (valider, modifier, reporter)
     */
    public function updatePayments(Request $request, int $year, int $month, int $teacherId): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) {
                return response()->json([
                    'success' => false,
                    'message' => 'Période invalide',
                ], 422);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            $request->validate([
                'updates' => 'required|array',
                'updates.*.id' => 'required|integer',
                'updates.*.type' => 'required|in:lesson,subscription',
                'updates.*.action' => 'required|in:validate,modify,defer,unpaid',
                'updates.*.montant' => 'nullable|numeric|min:0',
                'updates.*.date_paiement' => 'nullable|date',
                'updates.*.non_paiement_reason' => 'nullable|string|max:500',
            ]);

            $updates = $request->input('updates', []);

            // Mois validés : figés. Ni le mois affiché, ni le mois d'où vient un paiement, ni celui
            // où il partirait (report, date modifiée) ne peuvent l'être.
            $validatedMonths = $this->snapshots->currentSummaries($clubId)->keys()->flip()->all();
            if (isset($validatedMonths[$year.'-'.$month])) {
                return $this->monthValidatedResponse($year, $month);
            }
            if ($locked = $this->validatedMonthTouchedByUpdates($updates, $validatedMonths, $year, $month, $teacherId, $clubId)) {
                return $this->monthValidatedResponse($locked[0], $locked[1]);
            }

            $updated = [];
            $deferred = [];

            foreach ($updates as $update) {
                if ($update['type'] === 'lesson') {
                    $lesson = \App\Models\Lesson::where('id', $update['id'])
                        ->where('teacher_id', $teacherId)
                        ->where('club_id', $clubId)
                        ->first();

                    if (! $lesson) {
                        continue;
                    }

                    if ($update['action'] === 'validate') {
                        // Valider le paiement : utiliser le montant actuel (price ou montant existant)
                        $lesson->date_paiement = Carbon::create($year, $month, 1)->endOfMonth();
                        if ($lesson->montant === null) {
                            $lesson->montant = $lesson->price;
                        }
                        // Supprimer la raison de non-paiement si elle existe
                        if ($lesson->notes && strpos($lesson->notes, '[NON PAYÉ]') !== false) {
                            $lesson->notes = preg_replace('/\[NON PAYÉ\].*?(\n|$)/', '', $lesson->notes);
                            $lesson->notes = trim($lesson->notes);
                        }
                        $lesson->save();
                        $updated[] = ['id' => $lesson->id, 'type' => 'lesson', 'action' => 'validated'];
                    } elseif ($update['action'] === 'modify') {
                        // Modifier le montant et/ou la date
                        if (isset($update['montant'])) {
                            $lesson->montant = $update['montant'];
                        }
                        if (isset($update['date_paiement'])) {
                            $lesson->date_paiement = Carbon::parse($update['date_paiement']);
                        }
                        $lesson->save();
                        $updated[] = ['id' => $lesson->id, 'type' => 'lesson', 'action' => 'modified'];
                    } elseif ($update['action'] === 'unpaid') {
                        // Marquer comme non payé avec raison
                        $lesson->date_paiement = null;
                        $lesson->montant = null;
                        // Ajouter la raison dans les notes
                        $reason = $update['non_paiement_reason'] ?? 'Non payé';
                        $existingNotes = $lesson->notes ?? '';
                        // Supprimer l'ancienne raison si elle existe
                        $existingNotes = preg_replace('/\[NON PAYÉ\].*?(\n|$)/', '', $existingNotes);
                        $existingNotes = trim($existingNotes);
                        // Ajouter la nouvelle raison
                        $lesson->notes = $existingNotes.($existingNotes ? "\n" : '').'[NON PAYÉ] '.$reason;
                        $lesson->save();
                        $updated[] = ['id' => $lesson->id, 'type' => 'lesson', 'action' => 'unpaid'];
                    } elseif ($update['action'] === 'defer') {
                        // Reporter au mois suivant
                        $nextMonth = Carbon::create($year, $month, 1)->addMonth();
                        $lesson->date_paiement = $nextMonth->endOfMonth();
                        $lesson->save();
                        $deferred[] = [
                            'id' => $lesson->id,
                            'type' => 'lesson',
                            'new_period' => [
                                'year' => $nextMonth->year,
                                'month' => $nextMonth->month,
                            ],
                        ];
                    }
                } elseif ($update['type'] === 'subscription') {
                    $subscription = SubscriptionInstance::where('id', $update['id'])
                        ->whereHas('subscription', function ($q) use ($clubId) {
                            $q->where('club_id', $clubId);
                        })
                        ->where(function ($q) use ($teacherId) {
                            $q->where('teacher_id', $teacherId)
                                ->orWhereHas('lessons', function ($query) use ($teacherId) {
                                    $query->where('teacher_id', $teacherId);
                                });
                        })
                        ->first();

                    if (! $subscription) {
                        continue;
                    }

                    if ($update['action'] === 'validate') {
                        // Valider le paiement
                        $subscription->date_paiement = Carbon::create($year, $month, 1)->endOfMonth();
                        $subscription->save();
                        $updated[] = ['id' => $subscription->id, 'type' => 'subscription', 'action' => 'validated'];
                    } elseif ($update['action'] === 'modify') {
                        // Modifier le montant et/ou la date
                        if (isset($update['montant'])) {
                            $subscription->montant = $update['montant'];
                        }
                        if (isset($update['date_paiement'])) {
                            $subscription->date_paiement = Carbon::parse($update['date_paiement']);
                        }
                        $subscription->save();
                        $updated[] = ['id' => $subscription->id, 'type' => 'subscription', 'action' => 'modified'];
                    } elseif ($update['action'] === 'defer') {
                        // Reporter au mois suivant
                        $nextMonth = Carbon::create($year, $month, 1)->addMonth();
                        $subscription->date_paiement = $nextMonth->endOfMonth();
                        $subscription->save();
                        $deferred[] = [
                            'id' => $subscription->id,
                            'type' => 'subscription',
                            'new_period' => [
                                'year' => $nextMonth->year,
                                'month' => $nextMonth->month,
                            ],
                        ];
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Paiements mis à jour avec succès',
                'data' => [
                    'updated' => $updated,
                    'deferred' => $deferred,
                ],
            ], 200);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la mise à jour des paiements', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des paiements',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Recharger un rapport avec option de réinitialiser ou garder les modifications
     */
    public function reloadReport(Request $request, int $year, int $month): JsonResponse
    {
        try {
            $clubId = $this->getClubId($request);

            if (! $clubId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun club associé à cet utilisateur',
                ], 403);
            }

            if ($response = $this->rejectPayrollPeriodInFuture($year, $month)) {
                return $response;
            }

            // Mois validé : ni recalcul ni réinitialisation des montants modifiés à la main.
            if ($this->snapshots->isValidated($clubId, $year, $month)) {
                return $this->monthValidatedResponse($year, $month);
            }

            $request->validate([
                'reset_manual_changes' => 'boolean',
            ]);

            $resetManualChanges = $request->input('reset_manual_changes', false);

            // Si on réinitialise, remettre les montants manuels à null pour les cours
            if ($resetManualChanges) {
                $startDate = Carbon::create($year, $month, 1)->startOfMonth();
                $endDate = Carbon::create($year, $month, 1)->endOfMonth();

                \App\Models\Lesson::where('club_id', $clubId)
                    ->whereBetween('date_paiement', [$startDate, $endDate])
                    ->whereNotNull('montant')
                    ->whereRaw('montant != price')
                    ->update(['montant' => null]);
            }

            $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);
            $stats = $this->calculateStats($report, $year, $month, $clubId);

            return response()->json([
                'success' => true,
                'message' => 'Rapport rechargé avec succès',
                'data' => [
                    'report' => $report,
                    'statistics' => $stats,
                    'period' => [
                        'year' => $year,
                        'month' => $month,
                        'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    ],
                    'reloaded_at' => now()->toDateTimeString(),
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('Erreur lors du rechargement du rapport', [
                'error' => $e->getMessage(),
                'year' => $year,
                'month' => $month,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du rechargement du rapport',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Valider un mois terminé : le rapport est figé en base (instantané) et relu tel quel ensuite.
     * Admin du club seulement, confirmation par mot de passe ou code 2FA.
     */
    public function validateMonth(ValidateClubPayrollMonthRequest $request, int $year, int $month): JsonResponse
    {
        $clubId = $this->getClubId($request);
        if (! $clubId) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun club associé à cet utilisateur',
            ], 403);
        }

        if ($response = $this->invalidPeriod($year, $month)) {
            return $response;
        }

        if (! CommissionCalculationService::isPayrollPeriodValidatable($year, $month)) {
            return response()->json([
                'success' => false,
                'message' => 'Seul un mois terminé peut être validé : le mois en cours est provisoire.',
                'data' => ['code' => 'PAYROLL_MONTH_NOT_VALIDATABLE'],
            ], 422);
        }

        // Contrôlé avant le secret : un code 2FA ne sert qu'une fois.
        if ($this->snapshots->isValidated($clubId, $year, $month)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce mois est déjà validé.',
                'data' => ['code' => 'PAYROLL_MONTH_ALREADY_VALIDATED'],
            ], 409);
        }

        $method = (string) $request->validated('confirmation_method');
        if ($refusal = $this->refuseInvalidConfirmation($request, $clubId, $year, $month, 'validation')) {
            return $refusal;
        }

        try {
            $snapshot = $this->snapshots->validate($clubId, $year, $month, $request->user(), $method);
        } catch (UniqueConstraintViolationException) {
            // Validation concurrente (double clic, deux onglets) : la première l'emporte.
            return response()->json([
                'success' => false,
                'message' => 'Ce mois est déjà validé.',
                'data' => ['code' => 'PAYROLL_MONTH_ALREADY_VALIDATED'],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mois validé : la paie de ce mois est figée.',
            'data' => ['validation' => $this->validationSummary($snapshot)],
        ], 201);
    }

    /**
     * Dévalider un mois : motif obligatoire, confirmation forte. L'instantané est conservé en
     * historique (qui, quand, motif, totaux avant) ; le mois redevient calculé avec les données du jour.
     */
    public function unvalidateMonth(UnvalidateClubPayrollMonthRequest $request, int $year, int $month): JsonResponse
    {
        $clubId = $this->getClubId($request);
        if (! $clubId) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun club associé à cet utilisateur',
            ], 403);
        }

        if ($response = $this->invalidPeriod($year, $month)) {
            return $response;
        }

        $snapshot = $this->snapshots->current($clubId, $year, $month);
        if (! $snapshot) {
            return response()->json([
                'success' => false,
                'message' => 'Ce mois n\'est pas validé.',
                'data' => ['code' => 'PAYROLL_MONTH_NOT_VALIDATED'],
            ], 404);
        }

        $method = (string) $request->validated('confirmation_method');
        if ($refusal = $this->refuseInvalidConfirmation($request, $clubId, $year, $month, 'devalidation')) {
            return $refusal;
        }

        $revoked = $this->snapshots->revoke($snapshot, $request->user(), $method, (string) $request->validated('reason'));
        if (! $revoked) {
            return response()->json([
                'success' => false,
                'message' => 'Ce mois n\'est plus validé.',
                'data' => ['code' => 'PAYROLL_MONTH_NOT_VALIDATED'],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mois dévalidé : la paie de ce mois est de nouveau calculée avec les données du jour.',
            'data' => ['revoked' => $this->validationSummary($revoked)],
        ], 200);
    }

    /**
     * Écart entre l'instantané d'un mois validé et un recalcul du jour, par enseignant.
     * Lecture seule : rien n'est modifié.
     */
    public function compareMonth(Request $request, int $year, int $month): JsonResponse
    {
        $clubId = $this->getClubId($request);
        if (! $clubId) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun club associé à cet utilisateur',
            ], 403);
        }

        if ($response = $this->invalidPeriod($year, $month)) {
            return $response;
        }

        $snapshot = $this->snapshots->current($clubId, $year, $month);
        if (! $snapshot) {
            return response()->json([
                'success' => false,
                'message' => 'Ce mois n\'est pas validé : il n\'y a rien à comparer.',
                'data' => ['code' => 'PAYROLL_MONTH_NOT_VALIDATED'],
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->snapshots->compare($snapshot) + [
                'validation' => $this->validationSummary($snapshot),
            ],
        ], 200);
    }

    /**
     * Mot de passe ou code 2FA incorrect : refus journalisé (sans le secret).
     */
    private function refuseInvalidConfirmation(ValidateClubPayrollMonthRequest $request, int $clubId, int $year, int $month, string $action): ?JsonResponse
    {
        $method = (string) $request->validated('confirmation_method');
        if ($this->confirmation->isValid(
            $request->user(),
            $method,
            $request->validated('password'),
            $request->validated('code'),
        )) {
            return null;
        }

        Log::warning('Paie club : confirmation refusée', [
            'action' => $action,
            'club_id' => $clubId,
            'year' => $year,
            'month' => $month,
            'user_id' => $request->user()->id,
            'method' => $method,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => false,
            'message' => $method === SensitiveActionConfirmation::METHOD_TOTP
                ? 'Code 2FA incorrect ou déjà utilisé.'
                : 'Mot de passe incorrect.',
            'data' => ['code' => 'PAYROLL_CONFIRMATION_INVALID'],
        ], 422);
    }

    /**
     * Premier mois validé que toucherait une mise à jour de paiement : mois actuel du paiement
     * (date de paiement, sinon date du cours) ou mois où il partirait (validation, report, date
     * modifiée). Null si aucun.
     *
     * @param  array<int, array<string, mixed>>  $updates
     * @param  array<string, mixed>  $validatedMonths  clés « année-mois »
     * @return array{0: int, 1: int}|null
     */
    private function validatedMonthTouchedByUpdates(array $updates, array $validatedMonths, int $year, int $month, int $teacherId, int $clubId): ?array
    {
        if ($validatedMonths === []) {
            return null;
        }

        foreach ($updates as $update) {
            $current = null;
            if ($update['type'] === 'lesson') {
                $lesson = \App\Models\Lesson::where('id', $update['id'])
                    ->where('teacher_id', $teacherId)
                    ->where('club_id', $clubId)
                    ->first();
                if (! $lesson) {
                    continue;
                }
                $current = $lesson->date_paiement ?? $lesson->start_time;
            } else {
                $subscription = SubscriptionInstance::where('id', $update['id'])
                    ->whereHas('subscription', fn ($q) => $q->where('club_id', $clubId))
                    ->first();
                if (! $subscription) {
                    continue;
                }
                $current = $subscription->date_paiement;
            }

            $months = [];
            if ($current) {
                $months[] = Carbon::parse($current);
            }
            $target = match ($update['action']) {
                'validate' => Carbon::create($year, $month, 1),
                'defer' => Carbon::create($year, $month, 1)->addMonth(),
                'modify' => ! empty($update['date_paiement']) ? Carbon::parse($update['date_paiement']) : null,
                default => null,
            };
            if ($target) {
                $months[] = $target;
            }

            foreach ($months as $date) {
                if (isset($validatedMonths[$date->year.'-'.$date->month])) {
                    return [(int) $date->year, (int) $date->month];
                }
            }
        }

        return null;
    }

    /**
     * Calculer les statistiques globales d'un rapport (calcul du jour)
     */
    private function calculateStats(array $report, int $year, int $month, ?int $clubId = null): array
    {
        return $this->reportService->statistics($report, $year, $month, $clubId);
    }
}
