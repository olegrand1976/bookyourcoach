<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubPayrollSnapshot;
use Carbon\Carbon;

/**
 * Rapport de prestations d'un enseignant pour un mois (fichier à contrôler envoyé à l'enseignant).
 *
 * Même source que l'écran « Paie » du club, jamais un calcul à part :
 * - mois validé : instantané figé ({@see ClubPayrollSnapshotService}), relu tel quel ;
 * - mois non validé : rapport du jour ({@see CommissionCalculationService::generatePayrollReportWithLines()}
 *   et {@see ClubPayrollReportService::teacherPayments()}), comme l'écran.
 *
 * Les montants et totaux viennent du rapport ; les lignes sont celles du « Détail par jour ».
 * Élèves : libellé de l'écran club (nom, « +N » pour un groupe), aucune donnée de contact.
 * Toutes les lectures sont filtrées par club_id.
 */
class TeacherPrestationReportService
{
    public const STATUS_PROVISIONAL = 'provisional';

    public const STATUS_VALIDATED = 'validated';

    public function __construct(
        private readonly CommissionCalculationService $calculation,
        private readonly ClubPayrollReportService $reports,
        private readonly ClubPayrollSnapshotService $snapshots,
    ) {}

    /**
     * Rapport d'un enseignant, ou null s'il n'a aucune prestation payée ce mois-là dans ce club.
     */
    public function forTeacher(int $clubId, int $year, int $month, int $teacherId): ?array
    {
        $source = $this->source($clubId, $year, $month, $teacherId);

        return $this->build($clubId, $year, $month, $teacherId, $source);
    }

    /**
     * Rapports de tous les enseignants du mois (un seul calcul pour le club), indexés par enseignant.
     *
     * @return array<int, array>
     */
    public function forClub(int $clubId, int $year, int $month): array
    {
        $source = $this->source($clubId, $year, $month, null);
        $result = [];
        foreach ($this->sortedTeacherIds($source['report']) as $teacherId) {
            $data = $this->build($clubId, $year, $month, $teacherId, $source);
            if ($data !== null) {
                $result[$teacherId] = $data;
            }
        }

        return $result;
    }

    /**
     * Enseignants du mois (ceux de l'écran « Paie »), triés par nom : id, nom, total.
     *
     * @return list<array{teacher_id: int, name: string, total_a_payer: float}>
     */
    public function teachersOfMonth(int $clubId, int $year, int $month): array
    {
        $snapshot = $this->snapshots->current($clubId, $year, $month);
        $report = $snapshot
            ? ($snapshot->payload['report'] ?? [])
            : $this->calculation->generatePayrollReport($year, $month, $clubId);

        return array_map(fn (int $teacherId) => [
            'teacher_id' => $teacherId,
            'name' => (string) ($report[$teacherId]['nom_enseignant'] ?? 'Enseignant #'.$teacherId),
            'total_a_payer' => round((float) ($report[$teacherId]['total_a_payer'] ?? 0), 2),
        ], $this->sortedTeacherIds($report));
    }

    /**
     * Nom de fichier : prestations_2026-11_prenom-nom.xlsx (sans accent ni espace).
     */
    public static function fileName(array $data): string
    {
        $slug = \Illuminate\Support\Str::slug($data['teacher']['name']) ?: 'enseignant-'.$data['teacher']['id'];

        return sprintf('prestations_%04d-%02d_%s.xlsx', $data['period']['year'], $data['period']['month'], $slug);
    }

    /**
     * @return array{report: array, lines_by_teacher: array, payments_by_teacher: array, snapshot: ?ClubPayrollSnapshot}
     */
    private function source(int $clubId, int $year, int $month, ?int $teacherId): array
    {
        $snapshot = $this->snapshots->current($clubId, $year, $month);
        if ($snapshot) {
            return [
                'report' => $snapshot->payload['report'] ?? [],
                'lines_by_teacher' => $snapshot->payload['lines_by_teacher'] ?? [],
                'payments_by_teacher' => $snapshot->payload['payments_by_teacher'] ?? [],
                'snapshot' => $snapshot,
            ];
        }

        $bundle = $this->calculation->generatePayrollReportWithLines($year, $month, $clubId, $teacherId);
        $payments = [];
        foreach (array_keys($bundle['report']) as $tid) {
            $payments[(int) $tid] = $this->reports->teacherPayments($year, $month, $clubId, (int) $tid, $bundle);
        }

        return [
            'report' => $bundle['report'],
            'lines_by_teacher' => $bundle['lines_by_teacher'],
            'payments_by_teacher' => $payments,
            'snapshot' => null,
        ];
    }

    /**
     * @return list<int>
     */
    private function sortedTeacherIds(array $report): array
    {
        $ids = array_map('intval', array_keys($report));
        usort($ids, fn (int $a, int $b) => [mb_strtolower((string) ($report[$a]['nom_enseignant'] ?? '')), $a]
            <=> [mb_strtolower((string) ($report[$b]['nom_enseignant'] ?? '')), $b]);

        return $ids;
    }

    private function build(int $clubId, int $year, int $month, int $teacherId, array $source): ?array
    {
        $row = $source['report'][$teacherId] ?? null;
        if ($row === null) {
            return null;
        }

        $club = Club::query()->whereKey($clubId)->first(['id', 'name', 'email']);
        $snapshot = $source['snapshot'];
        $paymentsLessons = collect($source['payments_by_teacher'][$teacherId]['lessons'] ?? [])->keyBy('id');

        $lines = [];
        $notCounted = [];
        $totals = ['lessons_amount' => 0.0, 'waiting_amount' => 0.0, 'subscriptions_amount' => 0.0, 'lessons_count' => 0];

        foreach ($source['lines_by_teacher'][$teacherId] ?? [] as $line) {
            $kind = $line['kind'] ?? 'lesson';
            $amount = round((float) ($line['amount'] ?? 0), 2);
            $date = ($line['sort_date'] ?? '0000-00-00') !== '0000-00-00' ? $line['sort_date'] : null;

            if ($kind === 'lesson') {
                $lessonId = (int) ($line['lesson_id'] ?? (int) preg_replace('/\D/', '', (string) ($line['reference'] ?? '')));
                $start = $line['start_time'] ?? substr((string) ($line['sort_time'] ?? ''), 0, 5);
                $duration = isset($line['duree_minutes']) ? (int) $line['duree_minutes'] : null;
                $lines[] = [
                    'nature' => 'Cours',
                    'date' => $date,
                    'start' => $start ?: null,
                    'end' => array_key_exists('end_time', $line) ? $line['end_time'] : $this->addMinutes($start, $duration),
                    'duration_minutes' => $duration,
                    'course_type' => $line['course_type'] ?? ($paymentsLessons[$lessonId]['course_type'] ?? null),
                    'students' => $line['student_display'] ?? null,
                    'basis_label' => (string) ($line['basis_label'] ?? ''),
                    'hourly_rate' => $line['hourly_rate'] ?? $this->rateFromLabel($line['basis_label'] ?? null),
                    'amount' => $amount,
                    'remark' => ! empty($line['replaced_teacher_name'])
                        ? 'Remplacement de '.$line['replaced_teacher_name']
                        : null,
                    'reference' => $line['reference'] ?? null,
                ];
                $totals['lessons_amount'] += $amount;
                $totals['lessons_count']++;
            } elseif ($kind === 'inter_lesson_gap') {
                $start = $line['start_time'] ?? substr((string) ($line['sort_time'] ?? ''), 0, 5);
                $duration = isset($line['duree_minutes']) ? (int) $line['duree_minutes'] : null;
                $lines[] = [
                    'nature' => 'Attente entre cours',
                    'date' => $date,
                    'start' => $start ?: null,
                    'end' => $line['end_time'] ?? $this->addMinutes($start, $duration),
                    'duration_minutes' => $duration,
                    'course_type' => null,
                    'students' => null,
                    'basis_label' => (string) ($line['basis_label'] ?? ''),
                    'hourly_rate' => $line['hourly_rate'] ?? null,
                    'amount' => $amount,
                    'remark' => null,
                    'reference' => $line['reference'] ?? null,
                ];
                $totals['waiting_amount'] += $amount;
            } else {
                $lines[] = [
                    'nature' => 'Abonnement / carnet',
                    'date' => $date,
                    'start' => null,
                    'end' => null,
                    'duration_minutes' => null,
                    'course_type' => null,
                    'students' => null,
                    'basis_label' => (string) ($line['label'] ?? $line['basis_label'] ?? ''),
                    'hourly_rate' => null,
                    'amount' => $amount,
                    'remark' => 'Paiement d\'abonnement sans séance reliée',
                    'reference' => $line['reference'] ?? null,
                ];
                $totals['subscriptions_amount'] += $amount;
            }
        }

        // Cours listés dans « Modifier les paiements » mais hors paie (marqués « non payé », sans base de calcul).
        foreach ($paymentsLessons as $lesson) {
            if (! empty($lesson['counted_in_payroll'])) {
                continue;
            }
            $markedUnpaid = ($lesson['non_paiement_reason'] ?? null) !== null || (float) ($lesson['commission'] ?? 0) > 0;
            $notCounted[] = [
                'date' => $lesson['date'] ?? null,
                'start' => $lesson['time'] ?? null,
                'course_type' => $lesson['course_type'] ?? null,
                'students' => $lesson['student_name'] ?? null,
                'reason' => $markedUnpaid
                    ? 'Marqué « non payé » par le club'.(! empty($lesson['non_paiement_reason']) ? ' : '.$lesson['non_paiement_reason'] : '')
                    : 'Aucune base de calcul (ni tarif horaire, ni prix)',
            ];
        }

        $now = Carbon::now((string) config('app.timezone'));
        $current = $year === (int) $now->year && $month === (int) $now->month;

        return [
            'club' => [
                'id' => $clubId,
                'name' => (string) ($club?->name ?? 'Club'),
                'email' => $club?->email && filter_var($club->email, FILTER_VALIDATE_EMAIL) ? $club->email : null,
            ],
            'teacher' => [
                'id' => $teacherId,
                'name' => (string) ($row['nom_enseignant'] ?? 'Enseignant #'.$teacherId),
            ],
            'period' => [
                'year' => $year,
                'month' => $month,
                'label' => Carbon::create($year, $month, 1)->locale('fr')->isoFormat('MMMM YYYY'),
            ],
            'status' => $snapshot ? self::STATUS_VALIDATED : self::STATUS_PROVISIONAL,
            'is_current_month' => $current,
            'snapshot_id' => $snapshot?->id,
            'validated_at' => $snapshot?->validated_at?->copy()->setTimezone((string) config('app.timezone')),
            'generated_at' => $now,
            'lines' => $lines,
            'not_counted' => $notCounted,
            'totals' => [
                'lessons_count' => $totals['lessons_count'],
                'lessons_minutes' => (int) ($row['total_duree_cours_minutes'] ?? 0),
                'waiting_minutes' => (int) ($row['total_duree_attente_minutes'] ?? 0),
                'lessons_amount' => round($totals['lessons_amount'], 2),
                'waiting_amount' => round($totals['waiting_amount'], 2),
                'subscriptions_amount' => round($totals['subscriptions_amount'], 2),
                // Total de l'écran « Paie » (rapport ou instantané), jamais recalculé ici.
                'total_a_payer' => round((float) ($row['total_a_payer'] ?? 0), 2),
            ],
        ];
    }

    private function addMinutes(?string $start, ?int $minutes): ?string
    {
        if (! $start || ! $minutes || ! preg_match('/^\d{2}:\d{2}$/', $start)) {
            return null;
        }

        return Carbon::createFromFormat('H:i', $start)->addMinutes($minutes)->format('H:i');
    }

    /** Ancien instantané (sans tarif sur la ligne) : « Tarif horaire (30.00 €/h × 60 min) ». */
    private function rateFromLabel(?string $label): ?float
    {
        return $label && preg_match('/([\d.]+) €\/h/u', $label, $m) ? (float) $m[1] : null;
    }
}
