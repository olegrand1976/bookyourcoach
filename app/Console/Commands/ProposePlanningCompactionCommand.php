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
 * Proposition de planning (toutes les 15 min) : pour chaque club, recalcule sur le planning actuel les changements de
 * moniteur à heure égale qui réduisent l'attente payée entre deux cours (en minutes, sans regarder les tarifs), pour demain (à partir de 18:00 la veille) et pour
 * aujourd'hui (jusqu'au premier cours). Un e-mail part aux responsables la première fois, puis à chaque fois que la
 * proposition change ; plus rien après le premier cours du jour. Rien n'est modifié : le club valide changement par
 * changement sur la page de la proposition.
 */
class ProposePlanningCompactionCommand extends Command
{
    protected $signature = 'planning:propose-compaction
                            {--club= : Limiter à un club_id}
                            {--date= : Jour proposé (Y-m-d) ; défaut = aujourd’hui et demain}
                            {--dry-run : Calculer et afficher sans enregistrer ni envoyer}
                            {--force : Renvoyer l’e-mail même si la proposition n’a pas changé}';

    protected $description = 'Proposition de planning : moins d’attente payée entre les cours sans changer les horaires des élèves, e-mail à chaque changement.';

    public function __construct(private readonly PlanningCompactionService $service)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $tz = LessonCalendarDate::timezone();
        $now = now($tz);
        $sendFrom = (string) config('bookyourcoach.planning_compaction.send_from', '18:00');
        if ($this->option('date')) {
            $dates = [Carbon::parse((string) $this->option('date'), $tz)->format('Y-m-d')];
        } else {
            $dates = [$now->toDateString()];
            if ($now->format('H:i') >= $sendFrom) {
                $dates[] = $now->copy()->addDay()->toDateString();
            }
        }
        $dryRun = (bool) $this->option('dry-run');

        $clubs = Club::query()->where('is_active', true)
            ->where('planning_compaction_max_changes', '>', 0)
            ->when($this->option('club'), fn ($q) => $q->where('id', (int) $this->option('club')))
            ->orderBy('id')->get();

        $sent = 0;
        foreach ($clubs as $club) {
            foreach ($dates as $ymd) {
                $first = $this->service->firstLessonStart($club, $ymd);
                if ($first === null || now()->greaterThanOrEqualTo($first)) {
                    continue; // pas de cours, ou les cours ont commencé : plus rien à proposer
                }
                if ($dryRun) {
                    $this->report($club, $ymd);

                    continue;
                }
                $sent += (int) $this->process($club, $ymd, $first);
            }
        }

        $this->info($dryRun ? 'Simulation : rien enregistré, aucun e-mail envoyé.' : "Terminé : e-mails envoyés {$sent}.");

        return self::SUCCESS;
    }

    private function process(Club $club, string $ymd, Carbon $first): bool
    {
        $proposal = $this->service->propose($club, $ymd);
        $fingerprint = $this->service->fingerprint($proposal);
        $previous = $proposal->mailed_fingerprint;

        if (! $this->option('force') && $previous === $fingerprint) {
            return false; // rien de nouveau depuis le dernier e-mail
        }
        if ($fingerprint === '' && ($previous === null || $previous === '')) {
            return false; // jamais rien proposé : pas d'e-mail
        }
        $kind = match (true) {
            $fingerprint === '' => ClubPlanningCompactionMail::KIND_WITHDRAWN,
            $previous === null || $previous === '' => ClubPlanningCompactionMail::KIND_FIRST,
            default => ClubPlanningCompactionMail::KIND_UPDATE,
        };

        $recipients = $club->stakeholderUsersNotifiableByMail();
        if ($recipients->isEmpty()) {
            $this->line("Club #{$club->id} : aucun e-mail responsable — skip.");

            return false;
        }

        $tz = LessonCalendarDate::timezone();
        $frontend = rtrim((string) config('app.frontend_url', ''), '/');
        $mail = new ClubPlanningCompactionMail(
            kind: $kind,
            clubName: $club->name,
            targetDateLabel: Carbon::parse($ymd, $tz)->locale('fr')->isoFormat('dddd D MMMM YYYY'),
            groups: $this->groupsForMail($proposal),
            teachers: $this->service->describeTeachers($proposal),
            revenueAmount: (float) $proposal->revenue_amount,
            currentCost: $proposal->currentCost(),
            proposedCost: $proposal->proposedCost(),
            currentWaitMinutes: (int) $proposal->current_gap_minutes,
            proposedWaitMinutes: (int) $proposal->proposed_gap_minutes,
            firstLessonLabel: $first->copy()->timezone($tz)->format('H:i'),
            remindersSent: $this->service->remindersAlreadySent($ymd),
            pageUrl: $frontend !== '' ? $frontend.'/club/proposition-planning?date='.$ymd : null,
        );
        $to = $recipients->first();
        $cc = $recipients->slice(1)->pluck('email')->filter()->values()->all();
        try {
            Mail::to($to->email)->cc($cc)->send($mail);
        } catch (\Throwable $e) {
            Log::error('Proposition de planning : envoi impossible', ['club_id' => $club->id, 'error' => $e->getMessage()]);

            return false;
        }

        $proposal->mailed_fingerprint = $fingerprint;
        $proposal->mail_count = (int) $proposal->mail_count + 1;
        $proposal->mailed_at = now();
        $proposal->save();
        Log::info('Proposition de planning envoyée', [
            'club_id' => $club->id, 'date' => $ymd, 'proposal_id' => $proposal->id, 'kind' => $kind,
            'changes' => count($proposal->reassignments ?? []), 'minutes' => $proposal->savingMinutes(), 'saving' => $proposal->savingAmount(),
        ]);

        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function groupsForMail(PlanningCompactionProposal $proposal): array
    {
        $groups = [];
        foreach ($this->service->describe($proposal) as $row) {
            $groups[$row['group']] ??= [
                'id' => $row['group'], 'minutes' => -$row['group_wait_minutes_delta'], 'saving' => $row['group_saving'], 'rows' => [],
            ];
            $groups[$row['group']]['rows'][] = $row;
        }

        return array_values($groups);
    }

    private function report(Club $club, string $ymd): void
    {
        $r = $this->service->compute($club, $ymd, (int) $club->planning_compaction_max_changes);
        $this->info(sprintf('club #%d — %s — %d cours — %s — CA %.2f € — coût moniteurs %.2f € → %.2f € (attente %d → %d min) — %d changement(s)',
            $club->id, $ymd, $r['lessons_count'], $r['status'], $r['revenue_amount'],
            $r['current']['total_amount'], $r['proposed']['total_amount'],
            $r['current']['wait_minutes'], $r['proposed']['wait_minutes'], count($r['changes'])));
        foreach ($r['changes'] as $c) {
            $this->line(sprintf('  cours #%d %s : moniteur #%d → #%d (groupe %d, seul : %d min d’attente, %+.2f € de coût)',
                $c['lesson_id'], substr($c['start_time'], 11, 5), $c['from_teacher_id'], $c['to_teacher_id'], $c['group'],
                $c['group_wait_minutes_delta'], -$c['group_saving_cents'] / 100));
        }
    }
}
