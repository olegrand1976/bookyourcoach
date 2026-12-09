<?php

namespace App\Console\Commands;

use App\Models\Lesson;
use App\Models\LessonReplacement;
use App\Models\SubscriptionInstance;
use App\Services\ClubPayrollSnapshotService;
use App\Services\CommissionCalculationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Synthèse base de données + résultat CommissionCalculationService pour un mois (debug / validation).
 * Lecture seule : aucune écriture en base.
 *
 * php artisan payroll:diagnose 2026 4
 * php artisan payroll:diagnose 2026 4 --club=12
 *
 * Voir docs/CONTROLE_PAIE_CLUB_2026-12-09.md (points à vérifier sur les données réelles).
 */
class PayrollDiagnosticCommand extends Command
{
    protected $signature = 'payroll:diagnose
                            {year? : Année (ex : 2026)}
                            {month? : Mois 1–12}
                            {--club= : Limiter au club (même périmètre que l\'écran paie du club)}
                            {--attente-max=60 : Seuil (minutes) au-delà duquel une attente entre cours est signalée}';

    protected $description = 'Affiche des compteurs SQL, le rapport de paie calculé et les cas sensibles d\'une période (lecture seule)';

    public function handle(CommissionCalculationService $commissionService, ClubPayrollSnapshotService $snapshots): int
    {
        $year = (int) ($this->argument('year') ?: now()->year);
        $month = (int) ($this->argument('month') ?: now()->month);
        $clubId = $this->option('club') !== null ? (int) $this->option('club') : null;
        $waitingThreshold = max(1, (int) $this->option('attente-max'));

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = Carbon::create($year, $month, 1)->endOfMonth();

        $this->info("Période : {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT)
            .' · timezone '.config('app.timezone')
            .($clubId !== null ? " · club #{$clubId}" : ' · tous les clubs'));

        $subscriptionScope = function ($query) use ($clubId) {
            if ($clubId !== null) {
                $query->whereHas('subscription', fn ($q) => $q->where('club_id', $clubId));
            }

            return $query;
        };

        $subPaid = $subscriptionScope(SubscriptionInstance::query())
            ->whereBetween('date_paiement', [$start, $end])
            ->whereNotNull('montant')
            ->where('montant', '>', 0)
            ->whereIn('status', ['active', 'completed'])
            ->count();

        $subWithPivot = $subscriptionScope(SubscriptionInstance::query())
            ->whereBetween('date_paiement', [$start, $end])
            ->whereHas('lessons')
            ->count();

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Instances abonnement (paiement dans le mois)', (string) $subPaid],
                ['… dont avec ≥1 cours (pivot)', (string) $subWithPivot],
            ]
        );

        // Même périmètre que le rapport (sans les congés club, filtrés ensuite).
        $base = $commissionService->payrollLessonsQuery($start, $end, $clubId, false);
        $markedUnpaid = $commissionService->payrollLessonsQuery($start, $end, $clubId, true)
            ->where('notes', 'like', '%[NON PAYÉ]%')
            ->count();

        $this->table(
            ['Cours dans le mois', 'Valeur'],
            [
                ['Enseignants distincts (hors carnet pivot)', (string) (clone $base)->whereDoesntHave('subscriptionInstances')->distinct()->count('teacher_id')],
                ['Enseignants distincts (cours sur carnet)', (string) (clone $base)->whereHas('subscriptionInstances')->distinct()->count('teacher_id')],
                ['Lignes cours hors carnet', (string) (clone $base)->whereDoesntHave('subscriptionInstances')->count()],
                ['Lignes cours sur carnet', (string) (clone $base)->whereHas('subscriptionInstances')->count()],
                ['Cours marqués [NON PAYÉ] (exclus)', (string) $markedUnpaid],
                ['Cours sans heure de fin (payés au prix, pas au tarif horaire)', (string) (clone $base)->whereNull('end_time')->count()],
            ]
        );

        $bundle = $commissionService->generatePayrollReportWithLines($year, $month, $clubId);
        $report = $bundle['report'];

        // Mois validé par le club : les totaux de paie sont ceux de l'instantané, jamais recalculés.
        $snapshot = $clubId !== null ? $snapshots->current($clubId, $year, $month) : null;
        if ($snapshot) {
            $comparison = $snapshots->compare($snapshot);
            $this->warn(sprintf(
                'Mois validé le %s par %s (règles %s) : totaux figés ci-dessous. Les compteurs et cas sensibles portent sur les données du jour.',
                $snapshot->validated_at?->format('d/m/Y H:i'),
                $snapshot->validated_by_name ?? '—',
                $snapshot->calculation_version
            ));
            $this->line(sprintf(
                'Total validé %.2f · recalcul du jour %.2f · écart %+.2f',
                $comparison['total_valide'],
                $comparison['total_actuel'],
                $comparison['ecart_total']
            ));
            $report = $snapshot->payload['report'] ?? [];
            $this->info('Instantané du mois validé : '.count($report).' ligne(s) enseignant');
        } else {
            $this->info('CommissionCalculationService : '.count($report).' ligne(s) enseignant');
        }

        foreach ($report as $id => $row) {
            $this->line(sprintf(
                '#%d %s — DCL %.2f NDCL %.2f total %.2f · cours %d min · attente %d min',
                $id,
                $row['nom_enseignant'],
                $row['total_commissions_dcl'],
                $row['total_commissions_ndcl'],
                $row['total_a_payer'],
                $row['total_duree_cours_minutes'] ?? 0,
                $row['total_duree_attente_minutes'] ?? 0
            ));
        }

        $this->newLine();
        $this->info('Cas sensibles (voir docs/CONTROLE_PAIE_CLUB_2026-12-09.md)');
        $this->table(['Contrôle', 'Nombre', 'Montant (€)'], $this->sensitiveChecks(
            $commissionService,
            $bundle['lines_by_teacher'],
            $year,
            $month,
            $start,
            $end,
            $clubId,
            $waitingThreshold
        ));

        $unassigned = $commissionService->unassignedSubscriptionPayments($year, $month, $clubId);
        if ($unassigned !== []) {
            $this->warn('Abonnements comptés dans la paie d\'aucun enseignant (à attribuer par le club) :');
            $this->table(
                ['Abonnement (instance)', 'Formule', 'Date paiement', 'Montant (€)'],
                array_map(fn (array $row) => [
                    (string) $row['subscription_instance_id'],
                    $row['formule'],
                    (string) $row['date_paiement'],
                    number_format($row['montant'], 2, ',', ' '),
                ], $unassigned)
            );
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $linesByTeacher
     * @return array<int, array<int, string>>
     */
    private function sensitiveChecks(
        CommissionCalculationService $commissionService,
        array $linesByTeacher,
        int $year,
        int $month,
        Carbon $start,
        Carbon $end,
        ?int $clubId,
        int $waitingThreshold
    ): array {
        $lines = collect($linesByTeacher)->flatten(1);
        $gaps = $lines->where('kind', 'inter_lesson_gap');
        $longGaps = $gaps->filter(fn ($l) => (int) ($l['duree_minutes'] ?? 0) > $waitingThreshold);
        $prepayments = $lines->where('kind', 'subscription_prepayment');
        $noHourly = $lines->where('kind', 'lesson')->filter(fn ($l) => ($l['basis'] ?? '') !== 'hourly_profile');

        // Trous laissés par un remplacement accepté : attente payée à l'enseignant d'origine
        // pendant un cours qu'il a cédé (question Q377).
        $replacementQuery = LessonReplacement::query()
            ->where('status', 'accepted')
            ->whereHas('lesson', function ($q) use ($start, $end, $clubId) {
                $q->whereBetween('start_time', [$start, $end]);
                if ($clubId !== null) {
                    $q->where('club_id', $clubId);
                }
            })
            ->with('lesson');
        $replacements = $replacementQuery->get();
        $replacementHoleCount = 0;
        $replacementHoleAmount = 0.0;
        foreach ($replacements as $replacement) {
            $lesson = $replacement->lesson;
            if (! $lesson || ! $lesson->start_time) {
                continue;
            }
            $teacherGaps = collect($linesByTeacher[$replacement->original_teacher_id] ?? [])
                ->where('kind', 'inter_lesson_gap')
                ->where('sort_date', $lesson->start_time->format('Y-m-d'));
            foreach ($teacherGaps as $gap) {
                $gapStart = Carbon::parse($gap['sort_date'].' '.$gap['sort_time']);
                $gapEnd = $gapStart->copy()->addMinutes((int) $gap['duree_minutes']);
                if ($lesson->start_time->lt($gapEnd) && ($lesson->end_time ?? $lesson->start_time)->gt($gapStart)) {
                    $replacementHoleCount++;
                    $replacementHoleAmount += (float) $gap['amount'];
                }
            }
        }

        // Annulations tardives décomptées de l'abonnement de l'élève, jamais payées (question Q376).
        $lateCancellations = Lesson::query()
            ->where('status', 'cancelled')
            ->where('cancellation_count_in_subscription', true)
            ->whereBetween('start_time', [$start, $end])
            ->when($clubId !== null, fn ($q) => $q->where('club_id', $clubId))
            ->with(['teacher.clubs', 'courseType', 'subscriptionInstances.subscription.template'])
            ->get();
        $lateCancellationAmount = $lateCancellations->sum(
            fn (Lesson $l) => $commissionService->lessonPayrollBreakdown($l)['amount']
        );

        $overlaps = $this->overlappingLessons($commissionService->payrollLessonsQuery($start, $end, $clubId)->get());

        // Abonnements payés dans le mois, sans enseignant ni cours relié : payés à personne
        // (signalés au club, jamais attribués automatiquement).
        $unassigned = collect($commissionService->unassignedSubscriptionPayments($year, $month, $clubId));

        return [
            ['Abonnements payés sans enseignant ni cours relié (payés à personne)', (string) $unassigned->count(), number_format((float) $unassigned->sum('montant'), 2, ',', ' ')],
            ['Attentes entre cours payées', (string) $gaps->count(), number_format((float) $gaps->sum('amount'), 2, ',', ' ')],
            ["… dont attentes > {$waitingThreshold} min", (string) $longGaps->count(), number_format((float) $longGaps->sum('amount'), 2, ',', ' ')],
            ['Attentes payées pendant un cours cédé (remplacement)', (string) $replacementHoleCount, number_format($replacementHoleAmount, 2, ',', ' ')],
            ['Remplacements acceptés (cours du mois)', (string) $replacements->count(), '—'],
            ['Annulations tardives non payées (si payées au tarif)', (string) $lateCancellations->count(), number_format((float) $lateCancellationAmount, 2, ',', ' ')],
            ['Paires de cours qui se chevauchent (même enseignant)', (string) $overlaps, '—'],
            ['Prépaiements carnet comptés en entier (sans cours relié)', (string) $prepayments->count(), number_format((float) $prepayments->sum('amount'), 2, ',', ' ')],
            ['Cours payés sans tarif horaire (prix, montant ou prorata)', (string) $noHourly->count(), number_format((float) $noHourly->sum('amount'), 2, ',', ' ')],
            ['Cours du mois reportés à un mois suivant', '—', number_format($commissionService->computeDeferredLessonsAmount($year, $month, $clubId), 2, ',', ' ')],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Lesson>  $lessons
     */
    private function overlappingLessons($lessons): int
    {
        $count = 0;
        foreach ($lessons->groupBy(fn (Lesson $l) => $l->teacher_id.'|'.optional($l->start_time)->format('Y-m-d')) as $dayLessons) {
            $sorted = $dayLessons->filter(fn (Lesson $l) => $l->start_time && $l->end_time)->sortBy('start_time')->values();
            for ($i = 0; $i < $sorted->count(); $i++) {
                for ($j = $i + 1; $j < $sorted->count(); $j++) {
                    if ($sorted[$j]->start_time->lt($sorted[$i]->end_time)) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }
}
