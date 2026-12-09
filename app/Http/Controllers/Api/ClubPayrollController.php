<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInstance;
use App\Services\CommissionCalculationService;
use Carbon\Carbon;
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
 */
class ClubPayrollController extends Controller
{
    protected $commissionCalculationService;

    public function __construct(CommissionCalculationService $commissionCalculationService)
    {
        $this->commissionCalculationService = $commissionCalculationService;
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

                $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);
                $stats = $this->calculateStats($report, $year, $month, $clubId);

                $reports[] = [
                    'year' => $year,
                    'month' => $month,
                    'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    'statistics' => $stats,
                    'teachers_count' => count($report),
                    'generated_at' => now()->toDateTimeString(),
                ];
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

                // Pour chaque période, régénérer le rapport avec les données actuelles
                foreach ($allPeriods as $period) {
                    $periodYear = (int) $period['year'];
                    $periodMonth = (int) $period['month'];

                    if (CommissionCalculationService::isPayrollPeriodInFuture($periodYear, $periodMonth)) {
                        continue;
                    }

                    // Régénérer le rapport avec les données actuelles (pas depuis les fichiers JSON)
                    $report = $this->commissionCalculationService->generatePayrollReport($periodYear, $periodMonth, $clubId);
                    $stats = $this->calculateStats($report, $periodYear, $periodMonth, $clubId);

                    $reports[] = [
                        'year' => $periodYear,
                        'month' => $periodMonth,
                        'month_name' => Carbon::create($periodYear, $periodMonth, 1)->locale('fr')->monthName,
                        'statistics' => $stats,
                        'teachers_count' => count($report),
                        'generated_at' => now()->toDateTimeString(), // Toujours à jour car régénéré
                    ];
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
                    'period' => [
                        'year' => $year,
                        'month' => $month,
                        'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    ],
                    'generated_at' => now()->toDateTimeString(),
                ],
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

            $bundle = $this->commissionCalculationService->generatePayrollReportWithLines($year, $month, $clubId);

            return response()->json([
                'success' => true,
                'data' => [
                    'lines_by_teacher' => $bundle['lines_by_teacher'],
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

            $report = $this->commissionCalculationService->generatePayrollReport($year, $month, $clubId);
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

            $startDate = Carbon::create($year, $month, 1)->startOfMonth();
            $endDate = Carbon::create($year, $month, 1)->endOfMonth();

            // Même périmètre et même calcul que le rapport (contrôle paie A2) : cours sur abonnement
            // compris, montant = tarif horaire × durée quand il existe. Les cours marqués « non payé »
            // sont listés (pour pouvoir les valider à nouveau) mais restent hors des totaux.
            $lessons = $this->commissionCalculationService
                ->payrollLessonsQuery($startDate, $endDate, $clubId, true)
                ->where('teacher_id', $teacherId)
                ->with(['teacher.clubs', 'courseType', 'student.user', 'students.user', 'subscriptionInstances.subscription.template'])
                ->orderBy('start_time')
                ->get();

            $lessons = $this->commissionCalculationService->excludeLessonsOnClubClosureDays(
                $lessons,
                $startDate,
                $endDate,
                $clubId
            );

            $lessons = $lessons->map(function ($lesson) {
                $payroll = $this->commissionCalculationService->lessonPayrollBreakdown($lesson);

                // Extraire la raison du non-paiement depuis les notes
                $nonPaiementReason = null;
                if ($lesson->notes && preg_match('/\[NON PAYÉ\]\s*(.+?)(?:\n|$)/', $lesson->notes, $matches)) {
                    $nonPaiementReason = trim($matches[1]);
                }
                $markedUnpaid = $lesson->notes && str_contains($lesson->notes, '[NON PAYÉ]');

                return [
                    'id' => $lesson->id,
                    'type' => 'lesson',
                    'date' => $lesson->start_time->format('Y-m-d'),
                    'date_paiement' => $lesson->date_paiement ? $lesson->date_paiement->format('Y-m-d') : null,
                    'time' => $lesson->start_time->format('H:i'),
                    'course_type' => $lesson->courseType ? $lesson->courseType->name : 'Non défini',
                    'student_name' => $lesson->student?->user?->name ?? ($lesson->students->first()?->user?->name ?? 'Non défini'),
                    'price' => (float) $lesson->price,
                    'montant' => $lesson->montant ? (float) $lesson->montant : null,
                    'montant_initial' => (float) $lesson->price,
                    'commission' => round($payroll['amount'], 2),
                    'commission_basis' => $payroll['basis_label'],
                    'duree_minutes' => $payroll['duree_minutes'],
                    'segment' => $payroll['segment'],
                    'est_legacy' => $payroll['segment'] === 'NDCL',
                    'is_subscription_lesson' => $lesson->subscriptionInstances->isNotEmpty(),
                    'counted_in_payroll' => ! $markedUnpaid && $payroll['amount'] > 0,
                    'status' => $lesson->status,
                    'is_manual_override' => $lesson->montant !== null && $lesson->montant != $lesson->price,
                    'non_paiement_reason' => $nonPaiementReason,
                ];
            });

            // Abonnements payés durant la période. Seuls ceux sans cours relié comptent dans la paie
            // (montant du carnet) ; dès qu'un cours y est relié, la paie passe par les cours.
            $subscriptions = SubscriptionInstance::whereHas('subscription', function ($q) use ($clubId) {
                $q->where('club_id', $clubId);
            })
                ->where(function ($q) use ($teacherId) {
                    $q->where('teacher_id', $teacherId)
                        ->orWhereHas('lessons', function ($query) use ($teacherId) {
                            $query->where('teacher_id', $teacherId);
                        });
                })
                ->whereBetween('date_paiement', [$startDate, $endDate])
                ->whereNotNull('montant')
                ->where('montant', '>', 0)
                ->whereIn('status', ['active', 'completed'])
                ->withCount('lessons')
                ->with(['subscription', 'teacher.user'])
                ->orderBy('date_paiement')
                ->get()
                ->map(function ($instance) use ($teacherId) {
                    $counted = $instance->lessons_count === 0 && (int) $instance->teacher_id === $teacherId;
                    $segment = $instance->est_legacy === false ? 'DCL' : 'NDCL';

                    return [
                        'id' => $instance->id,
                        'type' => 'subscription',
                        'date_paiement' => $instance->date_paiement ? $instance->date_paiement->format('Y-m-d') : null,
                        'subscription_name' => $instance->subscription?->name ?? 'Abonnement',
                        'montant' => (float) $instance->montant,
                        'montant_initial' => (float) $instance->montant,
                        'commission' => $counted ? $this->commissionCalculationService->calculateCommission($instance) : 0.0,
                        'counted_in_payroll' => $counted,
                        'payroll_note' => $counted ? null : 'Payé via les cours reliés à l\'abonnement',
                        'segment' => $segment,
                        'est_legacy' => $segment === 'NDCL',
                        'status' => $instance->status,
                        'is_manual_override' => false, // Les abonnements n'ont pas de montant initial différent
                    ];
                });

            // Attente rémunérée entre cours : reprise telle quelle du rapport (même calcul).
            $bundle = $this->commissionCalculationService->generatePayrollReportWithLines($year, $month, $clubId, $teacherId);
            $reportRow = $bundle['report'][$teacherId] ?? null;
            $totalAttente = collect($bundle['lines_by_teacher'][$teacherId] ?? [])
                ->where('kind', 'inter_lesson_gap')
                ->sum('amount');

            $countedLessons = $lessons->where('counted_in_payroll', true);
            $countedSubscriptions = $subscriptions->where('counted_in_payroll', true);
            $totalLessons = $countedLessons->sum('commission');
            $totalSubscriptions = $countedSubscriptions->sum('commission');

            return response()->json([
                'success' => true,
                'data' => [
                    'teacher_id' => $teacherId,
                    'period' => [
                        'year' => $year,
                        'month' => $month,
                        'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
                    ],
                    'lessons' => $lessons->values(),
                    'subscriptions' => $subscriptions->values(),
                    'totals' => [
                        'total_lessons' => round($totalLessons, 2),
                        'total_subscriptions' => round($totalSubscriptions, 2),
                        'total_attente' => round($totalAttente, 2),
                        'total_duree_attente_minutes' => (int) ($reportRow['total_duree_attente_minutes'] ?? 0),
                        'total_commissions_dcl' => round((float) ($reportRow['total_commissions_dcl'] ?? 0), 2),
                        'total_commissions_ndcl' => round((float) ($reportRow['total_commissions_ndcl'] ?? 0), 2),
                        'total_a_payer' => round($totalLessons + $totalSubscriptions + $totalAttente, 2),
                    ],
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
     * Calculer les statistiques globales d'un rapport
     */
    private function calculateStats(array $report, int $year, int $month, ?int $clubId = null): array
    {
        $totalDcl = 0;
        $totalNdcl = 0;
        $totalAPayer = 0;
        $totalMinutesCours = 0;
        $totalMinutesAttente = 0;

        foreach ($report as $data) {
            $totalDcl += $data['total_commissions_dcl'] ?? 0;
            $totalNdcl += $data['total_commissions_ndcl'] ?? 0;
            $totalAPayer += $data['total_a_payer'];
            $totalMinutesCours += (int) ($data['total_duree_cours_minutes'] ?? 0);
            $totalMinutesAttente += (int) ($data['total_duree_attente_minutes'] ?? 0);
        }

        // Report du mois suivant (négatif, informatif) : cours donnés ce mois-ci mais reportés à un
        // mois ultérieur (action « reporter »), au montant de paie du rapport (tarif horaire compris).
        // Ils sont déjà hors du total à payer : on ne les retire pas une seconde fois (contrôle paie A1).
        // Les paiements d'abonnement n'y figurent plus : rien ne distingue un paiement reporté d'un
        // paiement normal du mois suivant.
        $deferredAmount = $this->commissionCalculationService->computeDeferredLessonsAmount($year, $month, $clubId);
        $reportMoisSuivant = $deferredAmount > 0 ? -$deferredAmount : 0.0;

        // Total payé ce mois-ci = total à payer (les reports en sont déjà exclus).
        $totalPaye = $totalAPayer;

        // Paiements d'abonnement comptés dans la paie d'aucun enseignant (pas d'enseignant, aucun cours
        // relié) : signalés au club, jamais attribués automatiquement (décision du 09/12/2026).
        $unassigned = $clubId !== null
            ? $this->commissionCalculationService->unassignedSubscriptionPayments($year, $month, $clubId)
            : [];

        $vhRounded = $totalMinutesCours > 0 ? round($totalMinutesCours / 60.0, 2) : 0.0;
        $vhHuman = CommissionCalculationService::formatTotalMinutesAsFrenchHourLabel($totalMinutesCours);
        $attenteHuman = CommissionCalculationService::formatTotalMinutesAsFrenchHourLabel($totalMinutesAttente);

        return [
            'nombre_enseignants' => count($report),
            'total_commissions_dcl' => round($totalDcl, 2),
            'total_commissions_ndcl' => round($totalNdcl, 2),
            'total_a_payer' => round($totalAPayer, 2),
            'total_duree_cours_minutes' => $totalMinutesCours,
            'total_duree_cours_display' => $totalMinutesCours > 0 ? $totalMinutesCours.' min (séances)' : '0 min',
            'total_duree_attente_minutes' => $totalMinutesAttente,
            'total_duree_attente_display' => $totalMinutesAttente > 0
                ? $attenteHuman.' (= '.$totalMinutesAttente.' min)'
                : '0 h',
            'total_heures_cours' => $vhRounded,
            'total_heures_cours_display' => $totalMinutesCours > 0
                ? $vhHuman.' (= '.$totalMinutesCours.' min)'
                : '0 h',
            'report_mois_suivant' => round($reportMoisSuivant, 2), // Négatif
            'total_paye' => round($totalPaye, 2),
            'abonnements_sans_enseignant' => count($unassigned),
            'montant_abonnements_sans_enseignant' => round(array_sum(array_column($unassigned, 'montant')), 2),
        ];
    }
}
