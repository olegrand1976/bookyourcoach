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
 * Proposition de planning (toutes les 15 min) : changements de moniteur à heure égale qui réduisent l'attente payée
 * entre deux cours (en minutes, sans regarder les tarifs), pour demain (à partir de 18:00 la veille) et pour
 * aujourd'hui (jusqu'au premier cours).
 *
 * - Récapitulatif du soir : chaque soir à partir de 18:00, un e-mail pour le lendemain, même s'il n'y a rien à
 *   proposer (« aucun changement », avec l'attente actuelle).
 * - Ensuite, le calcul n'est refait que si le planning du jour a changé depuis le dernier contrôle (empreinte du
 *   planning, une requête) ; un e-mail ne part que si la proposition elle-même a changé. Plus rien après le premier
 *   cours du jour.
 *
 * Rien n'est modifié : le club valide changement par changement sur la page de la proposition.
 */
class ProposePlanningCompactionCommand extends Command
{
    protected $signature = 'planning:propose-compaction
                            {--club= : Limiter à un club_id}
                            {--date= : Jour proposé (Y-m-d) ; défaut = aujourd’hui et demain}
                            {--dry-run : Calculer et afficher sans enregistrer ni envoyer}
                            {--force : Recalculer et renvoyer l’e-mail même si rien n’a changé}';

    protected $description = 'Proposition de planning : récapitulatif chaque soir, puis recalcul et e-mail seulement quand le planning change.';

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
        $tomorrow = $now->copy()->addDay()->toDateString();
        $recapTime = $now->format('H:i') >= $sendFrom;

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
                $sent += (int) $this->process($club, $ymd, $first, $recapTime && $ymd === $tomorrow);
            }
        }

        $this->info($dryRun ? 'Simulation : rien enregistré, aucun e-mail envoyé.' : "Terminé : e-mails envoyés {$sent}.");

        return self::SUCCESS;
    }

    private function process(Club $club, string $ymd, Carbon $first, bool $recapTime): bool
    {
        $force = (bool) $this->option('force');
        $existing = PlanningCompactionProposal::query()
            ->where('club_id', $club->id)->whereDate('lesson_date', $ymd)->first();
        $planning = $this->service->planningFingerprint($club, $ymd, $existing?->rejected_lesson_ids ?? []);
        $recapDue = $recapTime && $existing?->recap_sent_at === null;

        if (! $force && ! $recapDue && $existing?->checked_planning_fingerprint === $planning) {
            return false; // planning inchangé depuis le dernier contrôle : pas de calcul
        }

        $proposal = $this->service->propose($club, $ymd);
        $proposal->checked_planning_fingerprint = $planning;
        $proposal->save();
        $fingerprint = $this->service->fingerprint($proposal);
        $previous = $proposal->mailed_fingerprint;

        if ($recapDue) {
            // Récapitulatif du soir : toujours un e-mail, même sans rien à proposer.
            $kind = $fingerprint === '' ? ClubPlanningCompactionMail::KIND_NONE : ClubPlanningCompactionMail::KIND_FIRST;
        } else {
            if (! $force && $previous === $fingerprint) {
                return false; // la proposition n'a pas changé : pas d'e-mail
            }
            if ($fingerprint === '' && ($previous === null || $previous === '')) {
                return false; // toujours rien à proposer : pas d'e-mail
            }
            $kind = match (true) {
                $fingerprint === '' => ClubPlanningCompactionMail::KIND_WITHDRAWN,
                $previous === null || $previous === '' => ClubPlanningCompactionMail::KIND_FIRST,
                default => ClubPlanningCompactionMail::KIND_UPDATE,
            };
        }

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
            lessonsCount: (int) $proposal->lessons_count,
            tooComplex: $proposal->status === PlanningCompactionProposal::STATUS_TOO_COMPLEX,
        );
        $to = $recipients->first();
        $cc = $recipients->slice(1)->pluck('email')->filter()->values()->all();
        try {
            Mail::to($to->email)->cc($cc)->send($mail);
        } catch (\Throwable $e) {
            Log::error('Proposition de planning : envoi impossible', ['club_id' => $club->id, 'error' => $e->getMessage()]);
            // Pas d'e-mail parti : le prochain passage doit recalculer et réessayer, même si le planning ne change pas.
            $proposal->checked_planning_fingerprint = null;
            $proposal->save();

            return false;
        }

        $proposal->mailed_fingerprint = $fingerprint;
        $proposal->mail_count = (int) $proposal->mail_count + 1;
        $proposal->mailed_at = now();
        if ($recapDue) {
            $proposal->recap_sent_at = now();
        }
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
