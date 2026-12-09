<?php

namespace App\Services;

use App\Models\ClubPayrollSnapshot;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mois de paie validés par le club (Q378 = b, 09/12/2026).
 *
 * - valider : fige en base tout ce que l'écran montre du mois (instantané) ;
 * - lire : un mois validé est relu depuis l'instantané, jamais recalculé ;
 * - comparer : écart instantané / recalcul du jour, par enseignant, sans rien écrire ;
 * - dévalider : l'instantané passe en historique (motif, qui, quand), il n'est jamais écrasé.
 *
 * Toutes les lectures sont filtrées par club_id.
 */
class ClubPayrollSnapshotService
{
    /** Colonnes du résumé (liste des mois, badge, historique) : sans le détail figé. */
    private const SUMMARY_COLUMNS = [
        'id', 'club_id', 'year', 'month', 'is_current', 'calculation_version', 'teachers_count',
        'total_commissions_dcl', 'total_commissions_ndcl', 'total_a_payer', 'statistics',
        'validated_by_user_id', 'validated_by_name', 'validated_at', 'validation_confirmation_method',
        'revoked_by_user_id', 'revoked_by_name', 'revoked_at', 'revocation_reason',
        'revocation_confirmation_method', 'created_at', 'updated_at',
    ];

    public function __construct(
        private readonly ClubPayrollReportService $reports,
        private readonly CommissionCalculationService $calculation,
    ) {}

    /** Instantané en vigueur du mois, avec son détail figé. */
    public function current(int $clubId, int $year, int $month): ?ClubPayrollSnapshot
    {
        return ClubPayrollSnapshot::forClub($clubId)->current()->forPeriod($year, $month)->first();
    }

    /** Le mois est-il validé ? (sans charger le détail) */
    public function isValidated(int $clubId, int $year, int $month): bool
    {
        return ClubPayrollSnapshot::forClub($clubId)->current()->forPeriod($year, $month)->exists();
    }

    /**
     * Mois validés du club, indexés « année-mois », sans le détail figé.
     *
     * @return Collection<string, ClubPayrollSnapshot>
     */
    public function currentSummaries(int $clubId): Collection
    {
        return ClubPayrollSnapshot::forClub($clubId)
            ->current()
            ->select(self::SUMMARY_COLUMNS)
            ->get()
            ->keyBy(fn (ClubPayrollSnapshot $s) => $s->year.'-'.$s->month);
    }

    /**
     * Validations retirées du mois (plus récente d'abord), sans le détail figé.
     *
     * @return Collection<int, ClubPayrollSnapshot>
     */
    public function history(int $clubId, int $year, int $month): Collection
    {
        return ClubPayrollSnapshot::forClub($clubId)
            ->forPeriod($year, $month)
            ->whereNull('is_current')
            ->select(self::SUMMARY_COLUMNS)
            ->orderByDesc('revoked_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Fige le mois. L'appelant a vérifié le droit (admin du club), la période (mois terminé) et la
     * confirmation forte. Un second instantané en vigueur est refusé par l'index unique
     * (Illuminate\Database\UniqueConstraintViolationException).
     */
    public function validate(int $clubId, int $year, int $month, User $user, string $confirmationMethod): ClubPayrollSnapshot
    {
        $payload = $this->reports->livePayload($clubId, $year, $month);
        $statistics = $payload['statistics'];

        $snapshot = DB::transaction(fn () => ClubPayrollSnapshot::create([
            'club_id' => $clubId,
            'year' => $year,
            'month' => $month,
            'is_current' => true,
            'calculation_version' => CommissionCalculationService::CALCULATION_VERSION,
            'teachers_count' => count($payload['report']),
            'total_commissions_dcl' => $statistics['total_commissions_dcl'],
            'total_commissions_ndcl' => $statistics['total_commissions_ndcl'],
            'total_a_payer' => $statistics['total_a_payer'],
            'statistics' => $statistics,
            'payload' => $payload,
            'validated_by_user_id' => $user->id,
            'validated_by_name' => $this->displayName($user),
            'validated_at' => now(),
            'validation_confirmation_method' => $confirmationMethod,
        ]));

        Log::info('Paie club : mois validé (instantané figé)', [
            'club_id' => $clubId,
            'year' => $year,
            'month' => $month,
            'snapshot_id' => $snapshot->id,
            'user_id' => $user->id,
            'total_a_payer' => $statistics['total_a_payer'],
            'calculation_version' => CommissionCalculationService::CALCULATION_VERSION,
        ]);

        return $snapshot;
    }

    /**
     * Retire la validation : l'instantané reste en base (historique) avec qui, quand, pourquoi.
     * Renvoie null si l'instantané n'était plus en vigueur (dévalidation concurrente).
     */
    public function revoke(ClubPayrollSnapshot $snapshot, User $user, string $confirmationMethod, string $reason): ?ClubPayrollSnapshot
    {
        $updated = ClubPayrollSnapshot::query()
            ->whereKey($snapshot->id)
            ->where('club_id', $snapshot->club_id)
            ->where('is_current', true)
            ->update([
                'is_current' => null,
                'revoked_by_user_id' => $user->id,
                'revoked_by_name' => $this->displayName($user),
                'revoked_at' => now(),
                'revocation_reason' => $reason,
                'revocation_confirmation_method' => $confirmationMethod,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            return null;
        }

        Log::warning('Paie club : mois dévalidé', [
            'club_id' => $snapshot->club_id,
            'year' => $snapshot->year,
            'month' => $snapshot->month,
            'snapshot_id' => $snapshot->id,
            'user_id' => $user->id,
            'total_a_payer_avant' => $snapshot->total_a_payer,
            'reason' => $reason,
        ]);

        return $snapshot->fresh();
    }

    /**
     * Écart entre l'instantané et un recalcul du jour, par enseignant (lecture seule).
     * ecart = actuel − validé : positif si le recalcul paierait plus.
     */
    public function compare(ClubPayrollSnapshot $snapshot): array
    {
        $frozen = $snapshot->payload['report'] ?? [];
        $live = $this->calculation->generatePayrollReport($snapshot->year, $snapshot->month, $snapshot->club_id);
        $liveStatistics = $this->reports->statistics($live, $snapshot->year, $snapshot->month, $snapshot->club_id);

        $teacherIds = collect(array_keys($frozen))->merge(array_keys($live))->map(fn ($id) => (int) $id)->unique();

        $rows = $teacherIds->map(function (int $teacherId) use ($frozen, $live) {
            $before = $frozen[$teacherId] ?? null;
            $after = $live[$teacherId] ?? null;
            $validated = round((float) ($before['total_a_payer'] ?? 0), 2);
            $current = round((float) ($after['total_a_payer'] ?? 0), 2);

            return [
                'enseignant_id' => $teacherId,
                'nom_enseignant' => $before['nom_enseignant'] ?? $after['nom_enseignant'] ?? 'Enseignant #'.$teacherId,
                'total_valide' => $validated,
                'total_actuel' => $current,
                'ecart' => round($current - $validated, 2),
                'minutes_cours_valide' => (int) ($before['total_duree_cours_minutes'] ?? 0),
                'minutes_cours_actuel' => (int) ($after['total_duree_cours_minutes'] ?? 0),
                'minutes_attente_valide' => (int) ($before['total_duree_attente_minutes'] ?? 0),
                'minutes_attente_actuel' => (int) ($after['total_duree_attente_minutes'] ?? 0),
                'absent_du_mois_valide' => $before === null,
                'absent_du_calcul_actuel' => $after === null,
            ];
        })
            // Plus gros écarts d'abord (en valeur absolue), puis par nom.
            ->sort(fn (array $a, array $b) => [abs($b['ecart']), $a['nom_enseignant']] <=> [abs($a['ecart']), $b['nom_enseignant']])
            ->values();

        $validatedTotal = round((float) $snapshot->total_a_payer, 2);
        $currentTotal = round((float) $liveStatistics['total_a_payer'], 2);
        $frozenStatistics = $snapshot->statistics ?? [];

        return [
            'year' => $snapshot->year,
            'month' => $snapshot->month,
            'calculation_version_validee' => $snapshot->calculation_version,
            'calculation_version_actuelle' => CommissionCalculationService::CALCULATION_VERSION,
            'total_valide' => $validatedTotal,
            'total_actuel' => $currentTotal,
            'ecart_total' => round($currentTotal - $validatedTotal, 2),
            'abonnements_sans_enseignant_valide' => (int) ($frozenStatistics['abonnements_sans_enseignant'] ?? 0),
            'abonnements_sans_enseignant_actuel' => (int) ($liveStatistics['abonnements_sans_enseignant'] ?? 0),
            'has_differences' => $rows->contains(fn (array $row) => $row['ecart'] != 0.0
                || $row['minutes_cours_valide'] !== $row['minutes_cours_actuel']
                || $row['minutes_attente_valide'] !== $row['minutes_attente_actuel']),
            'teachers' => $rows->all(),
        ];
    }

    private function displayName(User $user): string
    {
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : (string) ($user->name ?? 'Utilisateur #'.$user->id);
    }
}
