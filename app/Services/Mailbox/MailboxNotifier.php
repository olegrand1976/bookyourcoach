<?php

namespace App\Services\Mailbox;

use App\Mail\ClubMailboxNewMessagesMail;
use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxNotificationSetting;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Prévient les responsables du club des nouveaux e-mails de la boîte commune.
 *
 * - Cloche (centre de notifications existant, table notifications) : une seule
 *   notification non lue par responsable et par club, mise à jour tant qu'elle n'est pas
 *   lue (anti-doublon). Aucun contenu d'e-mail : un nombre et un lien.
 * - E-mail, au choix de chacun (défaut : jamais, Q458) : immédiat regroupé (au plus un
 *   par intervalle) ou récapitulatif quotidien. Expéditeur et sujet au plus, jamais le
 *   corps ; curseur par responsable (dernier e-mail signalé) : un e-mail n'est jamais
 *   signalé deux fois.
 * - La pastille du menu et du tableau de bord lit les compteurs (ClubMailboxCounters).
 */
class MailboxNotifier
{
    public const TYPE_NEW_MESSAGES = 'mailbox_new_messages';

    public const TYPE_ASSIGNED = 'mailbox_assigned';

    public function __construct(private readonly ClubMailboxAccess $access) {}

    /**
     * Après un passage de synchro.
     *
     * @param  list<int>  $newMessageIds  e-mails copiés pendant ce passage, nouveaux et non lus
     */
    public function afterSync(ClubMailbox $mailbox, array $newMessageIds): void
    {
        $club = Club::query()->find($mailbox->club_id);
        if (! $club) {
            return;
        }

        foreach ($this->recipients($club) as $user) {
            $settings = ClubMailboxNotificationSetting::for($club->id, $user->id);

            if ($newMessageIds !== [] && $settings->in_app) {
                $this->bell($user, $club, count($newMessageIds));
            }
            if ($settings->email_frequency === ClubMailboxNotificationSetting::EMAIL_IMMEDIATE) {
                $this->sendImmediate($mailbox, $club, $user, $settings);
            }
        }
    }

    /**
     * Récapitulatif quotidien (commande mailbox:notify-digest), une fois par jour au plus.
     *
     * @return int nombre d'e-mails de récapitulatif envoyés
     */
    public function sendDailyDigests(ClubMailbox $mailbox): int
    {
        $club = Club::query()->find($mailbox->club_id);
        if (! $club) {
            return 0;
        }

        $sent = 0;
        foreach ($this->recipients($club) as $user) {
            $settings = ClubMailboxNotificationSetting::for($club->id, $user->id);
            if ($settings->email_frequency !== ClubMailboxNotificationSetting::EMAIL_DAILY) {
                continue;
            }
            if ($settings->last_emailed_at !== null && $settings->last_emailed_at->isSameDay(now())) {
                continue;
            }

            $pending = $this->pendingFor($mailbox, $settings, now()->subDay());
            if ($pending->isEmpty()) {
                continue;
            }
            if ($this->mail($mailbox, $club, $user, $settings, $pending, ClubMailboxNewMessagesMail::DAILY)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Un e-mail attribué à un autre responsable : il le voit dans sa cloche.
     */
    public function assigned(ClubMailboxMessage $message, User $assignee, User $by): void
    {
        if ($assignee->id === $by->id) {
            return;
        }
        $settings = ClubMailboxNotificationSetting::for($message->club_id, $assignee->id);
        if (! $settings->in_app) {
            return;
        }

        Notification::create([
            'user_id' => $assignee->id,
            'type' => self::TYPE_ASSIGNED,
            'title' => 'Un e-mail vous a été attribué',
            'message' => 'Un e-mail de la boîte du club vous a été attribué. Ouvrez la boîte e-mail pour le traiter.',
            'data' => [
                'club_id' => $message->club_id,
                'message_id' => $message->id,
                'url' => '/club/mailbox?message='.$message->id,
            ],
            'read' => false,
        ]);
    }

    /**
     * Responsables du club qui voient la boîte (même contrôle que l'écran).
     *
     * @return Collection<int, User>
     */
    private function recipients(Club $club): Collection
    {
        return $club->stakeholderUsers()
            ->filter(fn (User $user) => $this->access->adminClub($user)?->id === $club->id)
            ->values();
    }

    private function bell(User $user, Club $club, int $count): void
    {
        DB::transaction(function () use ($user, $club, $count) {
            $existing = Notification::query()
                ->where('user_id', $user->id)
                ->where('type', self::TYPE_NEW_MESSAGES)
                ->where('read', false)
                ->lockForUpdate()
                ->get()
                ->first(fn (Notification $n) => (int) ($n->data['club_id'] ?? 0) === $club->id);

            $total = $count + (int) ($existing?->data['count'] ?? 0);
            $attributes = [
                'title' => 'Nouveaux e-mails dans la boîte du club',
                'message' => $total === 1
                    ? '1 nouvel e-mail est arrivé dans la boîte du club.'
                    : $total.' nouveaux e-mails sont arrivés dans la boîte du club.',
                'data' => ['club_id' => $club->id, 'count' => $total, 'url' => '/club/mailbox'],
            ];

            if ($existing) {
                // Remonte en tête de la cloche sans créer de doublon.
                $existing->forceFill($attributes + ['created_at' => now()])->save();
            } else {
                Notification::create($attributes + [
                    'user_id' => $user->id,
                    'type' => self::TYPE_NEW_MESSAGES,
                    'read' => false,
                ]);
            }
        });
    }

    private function sendImmediate(ClubMailbox $mailbox, Club $club, User $user, ClubMailboxNotificationSetting $settings): void
    {
        $interval = max(1, (int) config('bookyourcoach.mailbox.notify_email_min_interval_minutes', 15));
        if ($settings->last_emailed_at !== null && $settings->last_emailed_at->greaterThan(now()->subMinutes($interval))) {
            // Regroupé : les e-mails restent en attente pour le prochain passage.
            return;
        }

        $pending = $this->pendingFor($mailbox, $settings, now()->subDay());
        if ($pending->isNotEmpty()) {
            $this->mail($mailbox, $club, $user, $settings, $pending, ClubMailboxNewMessagesMail::IMMEDIATE);
        }
    }

    /**
     * E-mails pas encore signalés à ce responsable, encore non lus et pas traités.
     * Sans curseur (premier envoi) : ceux du dernier jour seulement.
     *
     * @return Collection<int, ClubMailboxMessage>
     */
    private function pendingFor(ClubMailbox $mailbox, ClubMailboxNotificationSetting $settings, $since): Collection
    {
        $query = ClubMailboxMessage::query()
            ->forClub($mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id)
            ->whereNull('read_at')
            ->where('status', '!=', ClubMailboxMessage::STATUS_DONE)
            ->orderBy('id');

        if ((int) $settings->last_emailed_message_id > 0) {
            $query->where('id', '>', (int) $settings->last_emailed_message_id);
        } else {
            $query->where('received_at', '>=', $since);
        }

        return $query->get(['id', 'from_email', 'from_name', 'subject', 'received_at']);
    }

    /**
     * @param  Collection<int, ClubMailboxMessage>  $messages
     */
    private function mail(ClubMailbox $mailbox, Club $club, User $user, ClubMailboxNotificationSetting $settings, Collection $messages, string $kind): bool
    {
        $email = trim((string) $user->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $maxLines = max(1, (int) config('bookyourcoach.mailbox.notify_email_max_lines', 20));
        $lines = $messages->take($maxLines)->map(fn (ClubMailboxMessage $m) => [
            'from' => mb_substr((string) ($m->from_name ?: $m->from_email ?: '(sans expéditeur)'), 0, 80),
            'subject' => mb_substr((string) ($m->subject ?: '(sans objet)'), 0, 120),
        ])->values()->all();

        $frontend = rtrim((string) config('app.frontend_url', ''), '/');

        try {
            Mail::to($email)->send(new ClubMailboxNewMessagesMail(
                kind: $kind,
                clubName: (string) $club->name,
                mailboxAddress: (string) $mailbox->email_address,
                total: $messages->count(),
                lines: $lines,
                url: $frontend !== '' ? $frontend.'/club/mailbox' : null,
            ));
        } catch (\Throwable $e) {
            // Pas d'adresse ni de contenu dans le journal.
            Log::warning('Boîte e-mail du club : e-mail de notification non envoyé', [
                'club_id' => $club->id,
                'user_id' => $user->id,
                'kind' => $kind,
                'cause' => $e::class,
            ]);

            return false;
        }

        $settings->forceFill([
            'last_emailed_message_id' => max((int) $settings->last_emailed_message_id, (int) $messages->max('id')),
            'last_emailed_at' => now(),
        ])->save();

        return true;
    }
}
