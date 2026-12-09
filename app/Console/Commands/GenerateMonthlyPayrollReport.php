<?php

namespace App\Console\Commands;

use App\Services\ClubPayrollSnapshotService;
use App\Services\CommissionCalculationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Commande pour générer le rapport de paie mensuel des enseignants
 *
 * Cette commande génère un rapport détaillé des commissions dues aux enseignants
 * pour une période donnée, en distinguant les abonnements DCL (Déclaré) et NDCL (Non Déclaré).
 *
 * Usage:
 *   php artisan payroll:generate --month=11 --year=2025
 *   php artisan payroll:generate --month=11 --year=2025 --club=12   (même périmètre que l'écran paie du club ;
 *                                                                  mois validé : instantané figé, --recalcul pour le calcul du jour)
 *   php artisan payroll:generate (utilise le mois/année courants, tous les clubs)
 */
class GenerateMonthlyPayrollReport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'payroll:generate 
                            {--year= : Année (ex: 2025)}
                            {--month= : Mois (1-12)}
                            {--club= : Limiter au club (sinon tous les clubs, montants cumulés par enseignant)}
                            {--recalcul : Avec --club, recalculer même un mois validé (sinon : instantané figé à la validation)}
                            {--output=json : Format de sortie (json|table|csv)}
                            {--file= : Chemin du fichier de sortie (optionnel)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Génère un rapport de paie mensuel pour les enseignants (commissions DCL et NDCL)';

    /**
     * Service de calcul des commissions
     */
    private CommissionCalculationService $commissionService;

    /**
     * Create a new command instance.
     */
    public function __construct(
        CommissionCalculationService $commissionService,
        private readonly ClubPayrollSnapshotService $snapshots,
    ) {
        parent::__construct();
        $this->commissionService = $commissionService;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Récupérer les paramètres
        $year = (int) ($this->option('year') ?? Carbon::now()->year);
        $month = (int) ($this->option('month') ?? Carbon::now()->month);
        $outputFormat = $this->option('output') ?? 'json';
        $outputFile = $this->option('file');
        $clubId = $this->option('club') !== null ? (int) $this->option('club') : null;

        // Valider les paramètres
        if ($month < 1 || $month > 12) {
            $this->error('Le mois doit être entre 1 et 12.');

            return Command::FAILURE;
        }

        if ($year < 2000 || $year > 2100) {
            $this->error("L'année doit être entre 2000 et 2100.");

            return Command::FAILURE;
        }

        $this->info("Génération du rapport de paie pour {$month}/{$year}...");

        try {
            // Mois validé par le club : rapport figé à la validation (instantané), sauf --recalcul.
            $snapshot = $clubId !== null && ! $this->option('recalcul')
                ? $this->snapshots->current($clubId, $year, $month)
                : null;

            if ($snapshot) {
                $this->warn(sprintf(
                    'Mois validé le %s par %s (règles %s) : rapport figé, non recalculé (--recalcul pour le calcul du jour).',
                    $snapshot->validated_at?->format('d/m/Y H:i'),
                    $snapshot->validated_by_name ?? '—',
                    $snapshot->calculation_version
                ));
                $report = $snapshot->payload['report'] ?? [];
            } else {
                $report = $this->commissionService->generatePayrollReport($year, $month, $clubId);
            }

            if (empty($report)) {
                $this->warn("Aucun cours ni abonnement payé trouvé pour la période {$month}/{$year}.");

                return Command::SUCCESS;
            }

            // Afficher les statistiques
            $this->displayStatistics($report, $year, $month);

            // Générer la sortie selon le format demandé
            $output = $this->formatOutput($report, $outputFormat);

            // Afficher ou sauvegarder
            if ($outputFile) {
                file_put_contents($outputFile, $output);
                $this->info("Rapport sauvegardé dans : {$outputFile}");
            } else {
                $this->line($output);
            }

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Erreur lors de la génération du rapport : '.$e->getMessage());
            $this->error($e->getTraceAsString());

            return Command::FAILURE;
        }
    }

    /**
     * Afficher les statistiques du rapport
     */
    private function displayStatistics(array $report, int $year, int $month): void
    {
        $this->info("\n=== Statistiques du rapport {$month}/{$year} ===");

        $totalTeachers = count($report);
        $totalDcl = array_sum(array_column($report, 'total_commissions_dcl'));
        $totalNdcl = array_sum(array_column($report, 'total_commissions_ndcl'));
        $totalGlobal = array_sum(array_column($report, 'total_a_payer'));

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Nombre d\'enseignants', $totalTeachers],
                ['Total commissions DCL', number_format($totalDcl, 2, ',', ' ').' €'],
                ['Total commissions NDCL', number_format($totalNdcl, 2, ',', ' ').' €'],
                ['Total à payer', number_format($totalGlobal, 2, ',', ' ').' €'],
            ]
        );
    }

    /**
     * Formater la sortie selon le format demandé
     */
    private function formatOutput(array $report, string $format): string
    {
        return match ($format) {
            'json' => $this->formatJson($report),
            'table' => $this->formatTable($report),
            'csv' => $this->formatCsv($report),
            default => $this->formatJson($report),
        };
    }

    /**
     * Formater en JSON
     */
    private function formatJson(array $report): string
    {
        // Réorganiser pour avoir les IDs comme clés (comme demandé dans les specs)
        $formattedReport = [];
        foreach ($report as $teacherId => $data) {
            $formattedReport["enseignant_id_{$teacherId}"] = $data;
        }

        return json_encode($formattedReport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Formater en tableau (pour affichage console)
     */
    private function formatTable(array $report): string
    {
        $output = "\n=== Rapport détaillé par enseignant ===\n\n";

        $tableData = [];
        foreach ($report as $teacherId => $data) {
            $tableData[] = [
                $data['nom_enseignant'],
                number_format($data['total_commissions_dcl'] ?? 0, 2, ',', ' ').' €',
                number_format($data['total_commissions_ndcl'] ?? 0, 2, ',', ' ').' €',
                number_format($data['total_a_payer'], 2, ',', ' ').' €',
            ];
        }

        $this->table(
            ['Enseignant', 'Commissions DCL', 'Commissions NDCL', 'Total à payer'],
            $tableData
        );

        return '';
    }

    /**
     * Formater en CSV
     */
    private function formatCsv(array $report): string
    {
        $output = "Enseignant ID,Nom Enseignant,Total Commissions DCL,Total Commissions NDCL,Total à payer\n";

        foreach ($report as $teacherId => $data) {
            $output .= sprintf(
                "%d,%s,%.2f,%.2f,%.2f\n",
                $data['enseignant_id'],
                $data['nom_enseignant'],
                $data['total_commissions_dcl'] ?? 0,
                $data['total_commissions_ndcl'] ?? 0,
                $data['total_a_payer']
            );
        }

        return $output;
    }
}
