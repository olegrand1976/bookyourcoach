<?php

namespace App\Services;

use App\Mail\TeacherLessonReplacementValidationReminderMail;
use App\Models\Club;
use App\Models\LessonReplacement;
use App\Models\Teacher;
use App\Support\FrontendUrl;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Relance « réponse définitive à valider » : le cours a eu lieu mais la demande de remplacement est
 * toujours en attente (ni acceptée, ni refusée, ni supprimée). Tant que c'est le cas, l'enseignant
 * réel du cours n'est pas connu et la paie ne peut pas être calculée.
 *
 * Destinataires : les deux enseignants de l'échange (demandeur et remplaçant sollicité), chacun avec
 * ce qu'il peut faire (le remplaçant accepte ou refuse, le demandeur relance son collègue ou supprime
 * la demande). Un seul e-mail par enseignant et par club, qui regroupe toutes ses demandes dues.
 *
 * Calendrier (jours calendaires après le jour du cours) : J+1, J+3, J+7 — trois relances au plus,
 * une par jour au plus ; la dernière met les responsables du club en copie. Avant le cours, les
 * relances 48 h / 24 h existantes (SendLessonReplacementRemindersCommand) restent en place.
 * Anti-doublon : validation_reminders_count (étape atteinte) + last_validation_reminder_at.
 * Une commande en retard rattrape en une seule relance (l'étape saute directement au bon niveau).
 */
class LessonReplacementValidationReminderService
{
    /** Jours après le cours où une relance est due : 1re relance, 2e, dernière. */
    public const REMINDER_OFFSETS_DAYS = [1, 3, 7];

    /** Les cours plus anciens ne sont plus relancés (évite un rattrapage massif au premier passage). */
    public const LOOKBACK_DAYS = 30;

    public const ROLE_REQUESTER = 'requester';

    public const ROLE_SUBSTITUTE = 'substitute';

    /**
     * @return array{replacements: int, emails: int, final: int, errors: int, skipped_no_email: int}
     */
    public function run(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $now = $now ? $now->copy() : now();

        $stats = ['replacements' => 0, 'emails' => 0, 'final' => 0, 'errors' => 0, 'skipped_no_email' => 0];

        $due = $this->dueReplacements($now);
        $stats['replacements'] = $due->count();
        if ($due->isEmpty()) {
            return $stats;
        }

        // Regroupement par club puis par enseignant : un e-mail ne mélange jamais deux clubs.
        foreach ($due->groupBy(fn (array $row) => $row['replacement']->lesson->club_id) as $rows) {
            /** @var Club $club */
            $club = $rows->first()['replacement']->lesson->club;

            $byTeacher = [];
            foreach ($rows as $row) {
                $replacement = $row['replacement'];
                foreach ([
                    self::ROLE_SUBSTITUTE => $replacement->replacementTeacher,
                    self::ROLE_REQUESTER => $replacement->originalTeacher,
                ] as $role => $teacher) {
                    if (! $teacher) {
                        continue;
                    }
                    $byTeacher[$teacher->id]['teacher'] = $teacher;
                    $byTeacher[$teacher->id]['items'][] = [
                        'replacement' => $replacement,
                        'role' => $role,
                        'final' => $row['final'],
                    ];
                }
            }

            foreach ($byTeacher as $group) {
                $sent = $this->sendToTeacher($club, $group['teacher'], collect($group['items']), $dryRun);
                if ($sent === null) {
                    $stats['skipped_no_email']++;
                } elseif ($sent === false) {
                    $stats['errors']++;
                } else {
                    $stats['emails']++;
                }
            }
        }

        foreach ($due as $row) {
            if ($row['final']) {
                $stats['final']++;
            }
            if ($dryRun) {
                continue;
            }
            $replacement = $row['replacement'];
            $replacement->validation_reminders_count = $row['stage'];
            $replacement->last_validation_reminder_at = $now;
            $replacement->save();
        }

        return $stats;
    }

    /**
     * Demandes en attente dont le cours (non annulé, rattaché à un club) a eu lieu, pour lesquelles une
     * nouvelle étape de relance est atteinte et rien n'a été envoyé aujourd'hui.
     *
     * @return Collection<int, array{replacement: LessonReplacement, stage: int, final: bool}>
     */
    public function dueReplacements(CarbonInterface $now): Collection
    {
        $today = $now->copy()->startOfDay();
        $firstOffset = self::REMINDER_OFFSETS_DAYS[0];
        $maxStage = count(self::REMINDER_OFFSETS_DAYS);

        return LessonReplacement::query()
            ->where('status', 'pending')
            ->where('validation_reminders_count', '<', $maxStage)
            ->where(function ($q) use ($today) {
                $q->whereNull('last_validation_reminder_at')
                    ->orWhere('last_validation_reminder_at', '<', $today);
            })
            ->whereHas('lesson', function ($q) use ($today, $firstOffset) {
                $q->whereNotNull('club_id')
                    ->where('status', '!=', 'cancelled')
                    ->where('start_time', '<', $today->copy()->subDays($firstOffset - 1))
                    ->where('start_time', '>=', $today->copy()->subDays(self::LOOKBACK_DAYS));
            })
            ->with([
                'lesson.club',
                'lesson.courseType',
                'originalTeacher.user',
                'replacementTeacher.user',
            ])
            ->orderBy('id')
            ->get()
            ->map(function (LessonReplacement $replacement) use ($today) {
                $lessonDay = $replacement->lesson->start_time->copy()->startOfDay();
                $stage = $this->stageForDaysSince((int) $lessonDay->diffInDays($today));

                return [
                    'replacement' => $replacement,
                    'stage' => $stage,
                    'final' => $stage === count(self::REMINDER_OFFSETS_DAYS),
                ];
            })
            ->filter(fn (array $row) => $row['stage'] > (int) $row['replacement']->validation_reminders_count
                && $row['replacement']->lesson->club !== null)
            ->values();
    }

    public function stageForDaysSince(int $days): int
    {
        return count(array_filter(self::REMINDER_OFFSETS_DAYS, fn (int $offset) => $offset <= $days));
    }

    /**
     * @param  Collection<int, array{replacement: LessonReplacement, role: string, final: bool}>  $items
     * @return bool|null true = envoyé (ou simulé), false = erreur, null = pas d'adresse valide
     */
    private function sendToTeacher(Club $club, Teacher $teacher, Collection $items, bool $dryRun): ?bool
    {
        $teacher->loadMissing('user');
        $email = trim((string) $teacher->user?->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Relance validation remplacement : enseignant sans e-mail valide', [
                'club_id' => $club->id,
                'teacher_id' => $teacher->id,
            ]);

            return null;
        }

        $isFinal = $items->contains(fn (array $item) => $item['final']);
        $cc = [];
        if ($isFinal) {
            $cc = collect($club->stakeholderEmails())
                ->filter(fn ($e) => strtolower($e) !== strtolower($email))
                ->values()
                ->all();
        }

        if ($dryRun) {
            return true;
        }

        try {
            Mail::to($email)->send(new TeacherLessonReplacementValidationReminderMail(
                $club,
                $teacher,
                $items->sortBy(fn (array $item) => $item['replacement']->lesson->start_time)->values(),
                $isFinal,
                $cc,
                FrontendUrl::login('/teacher/dashboard#remplacements-a-valider'),
            ));

            Log::info('Relance validation remplacement envoyée', [
                'club_id' => $club->id,
                'teacher_id' => $teacher->id,
                'replacement_ids' => $items->map(fn (array $item) => $item['replacement']->id)->all(),
                'final' => $isFinal,
                'cc_count' => count($cc),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Relance validation remplacement en échec : '.$e->getMessage(), [
                'club_id' => $club->id,
                'teacher_id' => $teacher->id,
            ]);

            return false;
        }
    }
}
