<?php

namespace App\Console\Commands;

use App\Mail\ClubPlanningCompactionMail;
use App\Models\Club;
use App\Models\PlanningCompactionProposal;
use App\Services\LessonCalendarDate;
use App\Services\PlanningCompactionService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Proposition de planning de la veille (18:00) : pour chaque club, calcule les échanges de moniteurs à heure égale qui
 * réduisent l'attente payée du lendemain et l'envoie aux responsables. Rien n'est modifié : le club applique depuis
 * le planning, avant les rappels de 21:30.
 */
class ProposePlanningCompactionCommand extends Command
{
    protected $signature = 'planning:propose-compaction
                            {--club= : Limiter à un club_id}
                            {--date= : Jour proposé (Y-m-d), défaut = demain}
                            {--dry-run : Calculer et afficher sans enregistrer ni envoyer}
                            {--force : Renvoyer l’e-mail même s’il est déjà parti}';

    protected $description = 'Proposition de planning du lendemain : moins d’attente payée entre cours, sans changer les horaires des élèves.';

    public function __construct(private readonly PlanningCompactionService $service)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $tz = LessonCalendarDate::timezone();
        $target = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), $tz)->startOfDay()
            : now($tz)->addDay()->startOfDay();
        $ymd = $target->format('Y-m-d');
        $dryRun = (bool) $this->option('dry-run');

        $clubs = Club::query()->where('is_active', true)
            ->where('planning_compaction_max_changes', '>', 0)
            ->when($this->option('club'), fn ($q) => $q->where('id', (int) $this->option('club')))
            ->orderBy('id')->get();

        $proposed = 0;
        $sent = 0;
        foreach ($clubs as $club) {
            if ($dryRun) {
                $r = $this->service->compute($club, $ymd, (int) $club->planning_compaction_max_changes);
                $this->info(sprintf('club #%d — %s — %d cours — %s — attente %d min %.2f € → %d min %.2f € — %d changement(s)',
                    $club->id, $ymd, $r['lessons_count'], $r['status'], $r['current']['minutes'], $r['current']['amount'],
                    $r['proposed']['minutes'], $r['proposed']['amount'], count($r['changes'])));
                foreach ($r['changes'] as $c) {
                    $this->line(sprintf('  cours #%d %s : moniteur #%d → #%d (groupe %d)',
                        $c['lesson_id'], substr($c['start_time'], 11, 5), $c['from_teacher_id'], $c['to_teacher_id'], $c['group']));
                }
                if ($r['status'] === PlanningCompactionProposal::STATUS_PROPOSED) {
                    $proposed++;
                }

                continue;
            }

            $proposal = $this->service->propose($club, $ymd);
            if ($proposal->status !== PlanningCompactionProposal::STATUS_PROPOSED) {
                continue;
            }
            $proposed++;
            if ($proposal->mailed_at && ! $this->option('force')) {
                continue;
            }
            if (now()->greaterThanOrEqualTo($this->service->applyDeadline($proposal))) {
                continue;
            }

            $recipients = $club->stakeholderUsersNotifiableByMail();
            if ($recipients->isEmpty()) {
                $this->line("Club #{$club->id} : aucun e-mail responsable — skip.");

                continue;
            }

            $frontend = rtrim((string) config('app.frontend_url', ''), '/');
            $mail = new ClubPlanningCompactionMail(
                $club->name,
                $target->copy()->locale('fr')->isoFormat('dddd D MMMM YYYY'),
                $this->service->describe($proposal),
                (float) $proposal->current_gap_amount,
                (float) $proposal->proposed_gap_amount,
                (int) $proposal->current_gap_minutes,
                (int) $proposal->proposed_gap_minutes,
                $this->service->applyDeadline($proposal)->timezone($tz)->format('H:i'),
                $frontend !== '' ? $frontend.'/club/planning?date='.$ymd.'&proposition=1' : null,
            );
            $to = $recipients->first();
            $cc = $recipients->slice(1)->pluck('email')->filter()->values()->all();
            try {
                Mail::to($to->email)->cc($cc)->send($mail);
            } catch (\Throwable $e) {
                Log::error('Proposition de planning : envoi impossible', ['club_id' => $club->id, 'error' => $e->getMessage()]);

                continue;
            }
            $proposal->mailed_at = now();
            $proposal->save();
            $sent++;
            Log::info('Proposition de planning envoyée', [
                'club_id' => $club->id, 'date' => $ymd, 'proposal_id' => $proposal->id,
                'changes' => count($proposal->reassignments ?? []), 'gain' => $proposal->gainAmount(),
            ]);
        }

        $this->info("Terminé : propositions {$proposed}, e-mails envoyés {$sent}.");

        return self::SUCCESS;
    }
}
