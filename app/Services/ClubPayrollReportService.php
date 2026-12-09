<?php

namespace App\Services;

use App\Models\SubscriptionInstance;
use Carbon\Carbon;

/**
 * Rapport de paie d'un club calculé avec les données du jour (écran « Paie » du club) :
 * statistiques du mois, paiements d'un enseignant (fenêtre « Modifier les paiements ») et
 * contenu complet figé lors de la validation d'un mois ({@see ClubPayrollSnapshotService}).
 */
class ClubPayrollReportService
{
    public function __construct(private readonly CommissionCalculationService $calculation) {}

    /**
     * Statistiques globales d'un rapport.
     */
    public function statistics(array $report, int $year, int $month, ?int $clubId = null): array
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
        $deferredAmount = $this->calculation->computeDeferredLessonsAmount($year, $month, $clubId);
        $reportMoisSuivant = $deferredAmount > 0 ? -$deferredAmount : 0.0;

        // Total payé ce mois-ci = total à payer (les reports en sont déjà exclus).
        $totalPaye = $totalAPayer;

        // Paiements d'abonnement comptés dans la paie d'aucun enseignant (pas d'enseignant, aucun cours
        // relié) : signalés au club, jamais attribués automatiquement (décision du 09/12/2026).
        $unassigned = $clubId !== null
            ? $this->calculation->unassignedSubscriptionPayments($year, $month, $clubId)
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

    /**
     * Paiements d'un enseignant pour la période : cours (y compris ceux marqués « non payé »,
     * listés hors totaux) et abonnements, avec les totaux du rapport.
     *
     * @param  array{report: array, lines_by_teacher: array}|null  $clubBundle  rapport avec lignes du club entier
     *                                                                          déjà calculé (validation d'un mois) ; sinon calculé pour cet enseignant
     */
    public function teacherPayments(int $year, int $month, int $clubId, int $teacherId, ?array $clubBundle = null): array
    {
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = Carbon::create($year, $month, 1)->endOfMonth();

        // Même périmètre et même calcul que le rapport (contrôle paie A2) : cours sur abonnement
        // compris, montant = tarif horaire × durée quand il existe. Les cours marqués « non payé »
        // sont listés (pour pouvoir les valider à nouveau) mais restent hors des totaux.
        $lessons = $this->calculation
            ->payrollLessonsQuery($startDate, $endDate, $clubId, true)
            ->where('teacher_id', $teacherId)
            ->with(['teacher.clubs', 'courseType', 'student.user', 'students.user', 'subscriptionInstances.subscription.template'])
            ->orderBy('start_time')
            ->get();

        $lessons = $this->calculation->excludeLessonsOnClubClosureDays(
            $lessons,
            $startDate,
            $endDate,
            $clubId
        );

        $lessons = $lessons->map(function ($lesson) {
            $payroll = $this->calculation->lessonPayrollBreakdown($lesson);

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
                    'commission' => $counted ? $this->calculation->calculateCommission($instance) : 0.0,
                    'counted_in_payroll' => $counted,
                    'payroll_note' => $counted ? null : 'Payé via les cours reliés à l\'abonnement',
                    'segment' => $segment,
                    'est_legacy' => $segment === 'NDCL',
                    'status' => $instance->status,
                    'is_manual_override' => false, // Les abonnements n'ont pas de montant initial différent
                ];
            });

        // Attente rémunérée entre cours : reprise telle quelle du rapport (même calcul).
        $bundle = $clubBundle
            ?? $this->calculation->generatePayrollReportWithLines($year, $month, $clubId, $teacherId);
        $reportRow = $bundle['report'][$teacherId] ?? null;
        $totalAttente = collect($bundle['lines_by_teacher'][$teacherId] ?? [])
            ->where('kind', 'inter_lesson_gap')
            ->sum('amount');

        $countedLessons = $lessons->where('counted_in_payroll', true);
        $countedSubscriptions = $subscriptions->where('counted_in_payroll', true);
        $totalLessons = $countedLessons->sum('commission');
        $totalSubscriptions = $countedSubscriptions->sum('commission');

        return [
            'teacher_id' => $teacherId,
            'period' => [
                'year' => $year,
                'month' => $month,
                'month_name' => Carbon::create($year, $month, 1)->locale('fr')->monthName,
            ],
            'lessons' => $lessons->values()->all(),
            'subscriptions' => $subscriptions->values()->all(),
            'totals' => [
                'total_lessons' => round($totalLessons, 2),
                'total_subscriptions' => round($totalSubscriptions, 2),
                'total_attente' => round($totalAttente, 2),
                'total_duree_attente_minutes' => (int) ($reportRow['total_duree_attente_minutes'] ?? 0),
                'total_commissions_dcl' => round((float) ($reportRow['total_commissions_dcl'] ?? 0), 2),
                'total_commissions_ndcl' => round((float) ($reportRow['total_commissions_ndcl'] ?? 0), 2),
                'total_a_payer' => round($totalLessons + $totalSubscriptions + $totalAttente, 2),
            ],
        ];
    }

    /**
     * Tout ce que l'écran « Paie » montre d'un mois, calculé avec les données du jour :
     * contenu figé à la validation du mois.
     *
     * @return array{report: array, statistics: array, lines_by_teacher: array, unassigned_subscriptions: array, payments_by_teacher: array}
     */
    public function livePayload(int $clubId, int $year, int $month): array
    {
        $bundle = $this->calculation->generatePayrollReportWithLines($year, $month, $clubId);
        $report = $bundle['report'];

        // Enseignants du rapport, plus ceux dont tous les cours du mois sont marqués « non payé »
        // (absents du rapport, mais leurs paiements modifiés à la main font partie du mois figé).
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = Carbon::create($year, $month, 1)->endOfMonth();
        $teacherIds = collect(array_keys($report))
            ->merge(
                $this->calculation->payrollLessonsQuery($startDate, $endDate, $clubId, true)
                    ->distinct()
                    ->pluck('teacher_id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $payments = [];
        foreach ($teacherIds as $teacherId) {
            $payments[$teacherId] = $this->teacherPayments($year, $month, $clubId, $teacherId, $bundle);
        }

        return [
            'report' => $report,
            'statistics' => $this->statistics($report, $year, $month, $clubId),
            'lines_by_teacher' => $bundle['lines_by_teacher'],
            'unassigned_subscriptions' => $this->calculation->unassignedSubscriptionPayments($year, $month, $clubId),
            'payments_by_teacher' => $payments,
        ];
    }
}
