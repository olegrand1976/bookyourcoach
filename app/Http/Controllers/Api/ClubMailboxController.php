<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubMailbox\ConfirmMailboxActionRequest;
use App\Http\Requests\ClubMailbox\ConnectClubMailboxRequest;
use App\Http\Resources\ClubMailboxResource;
use App\Models\Club;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxNotificationSetting;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\ClubMailboxCounters;
use App\Services\Mailbox\ClubMailboxService;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\MailboxActionConfirmation;
use App\Services\Mailbox\MailboxActionService;
use App\Services\Mailbox\MailboxSyncReport;
use App\Services\Mailbox\MailboxSyncService;
use App\Services\Mailbox\OutgoingMailSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Boîte e-mail commune du club (messagerie miroir, lot 1) : état, connexion,
 * déconnexion, synchronisation à la demande. Responsables du club seulement.
 */
class ClubMailboxController extends Controller
{
    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly ClubMailboxService $mailboxes,
        private readonly MailboxActionConfirmation $confirmation,
        private readonly MailboxSyncService $sync,
        private readonly ClubMailboxCounters $counters,
        private readonly MailboxActionService $actions,
        private readonly OutgoingMailSanitizer $outgoing,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'mailbox' => ($mailbox = $this->mailbox($club)) ? new ClubMailboxResource($mailbox) : null,
                'defaults' => [
                    'imap_host' => config('bookyourcoach.mailbox.default_host'),
                    'imap_port' => (int) config('bookyourcoach.mailbox.default_port'),
                    'allowed_hosts' => config('bookyourcoach.mailbox.allowed_hosts', []),
                    'initial_days' => (int) config('bookyourcoach.mailbox.initial_days'),
                    'retention_days' => (int) config('bookyourcoach.mailbox.retention_days'),
                ],
            ],
            'message' => null,
        ]);
    }

    public function connect(ConnectClubMailboxRequest $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        if (! $this->confirmed($request)) {
            return $this->confirmationRefused($request);
        }

        try {
            $mailbox = $this->mailboxes->connect(
                $club,
                $request->user(),
                $request->settings(),
                (string) $request->validated('mailbox_password'),
            );
        } catch (ImapException $e) {
            Log::notice('Boîte e-mail du club : test de connexion refusé', [
                'club_id' => $club->id,
                'kind' => $e->kind,
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => ['code' => 'MAILBOX_CONNECTION_FAILED', 'kind' => $e->kind],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['mailbox' => new ClubMailboxResource($mailbox)],
            'message' => 'Boîte connectée. Les e-mails des '.(int) config('bookyourcoach.mailbox.initial_days').' derniers jours arrivent à la prochaine synchronisation.',
        ]);
    }

    public function disconnect(ConfirmMailboxActionRequest $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        if (! $this->confirmed($request)) {
            return $this->confirmationRefused($request);
        }

        $deleted = $this->mailboxes->disconnect($club, $request->user());

        return response()->json([
            'success' => true,
            'data' => ['messages_deleted' => $deleted],
            'message' => 'Boîte déconnectée : la copie de ses e-mails a été effacée d\'activibe. Les e-mails restent dans la boîte.',
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        $mailbox = $this->mailbox($club);
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        $report = $this->sync->sync($mailbox);

        if ($report->outcome === MailboxSyncReport::LOCKED) {
            return response()->json([
                'success' => false,
                'message' => 'Une synchronisation est déjà en cours : réessayez dans un instant.',
            ], 409);
        }

        $mailbox = $this->mailbox($club);
        $ok = $report->outcome === MailboxSyncReport::OK;

        return response()->json([
            'success' => $ok,
            'data' => [
                'mailbox' => $mailbox ? new ClubMailboxResource($mailbox) : null,
                'report' => $report->toArray(),
            ],
            'message' => $ok
                ? $report->fetched.' e-mail(s) copié(s)'.($report->pending > 0 ? ', '.$report->pending.' restant(s) au prochain passage.' : '.')
                : $report->error,
        ], $ok ? 200 : 422);
    }

    /**
     * Compteurs légers pour la pastille du menu et du tableau de bord (relus toutes les
     * minutes par l'écran). Sans boîte : tout à zéro.
     */
    public function counters(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }
        $mailbox = ClubMailbox::query()->where('club_id', $club->id)->first();

        return response()->json([
            'success' => true,
            'data' => [
                'connected' => $mailbox !== null,
                'status' => $mailbox?->status,
                'counters' => $mailbox ? $this->counters->for($mailbox, $request->user()) : null,
                'last_synced_at' => $mailbox?->last_synced_at?->toIso8601String(),
            ],
            'message' => null,
        ]);
    }

    /** Dossiers de la boîte (LIST), pour « Déplacer ». */
    public function folders(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }
        $mailbox = $this->mailbox($club);
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        try {
            $folders = $this->actions->folders($mailbox);
        } catch (ImapException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 502);
        }

        return response()->json(['success' => true, 'data' => ['folders' => $folders], 'message' => null]);
    }

    /**
     * Signature du club, ajoutée sous chaque message envoyé. Pas de confirmation forte :
     * elle ne touche ni à la connexion ni aux identifiants de la boîte.
     */
    public function signature(Request $request): JsonResponse
    {
        $validated = $request->validate(['signature_html' => ['nullable', 'string', 'max:10000']]);
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }
        $mailbox = $this->mailbox($club);
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        $clean = $this->outgoing->sanitize($validated['signature_html'] ?? null);
        $mailbox->forceFill(['signature_html' => $clean === '' ? null : $clean])->save();

        return response()->json([
            'success' => true,
            'data' => ['mailbox' => new ClubMailboxResource($this->mailbox($club))],
            'message' => 'Signature enregistrée.',
        ]);
    }

    /** Réglage personnel des notifications de nouveaux e-mails. */
    public function notificationSettings(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        if ($request->isMethod('put')) {
            $validated = $request->validate([
                'in_app' => ['required', 'boolean'],
                'email_frequency' => ['required', 'string', Rule::in(ClubMailboxNotificationSetting::EMAIL_FREQUENCIES)],
            ]);

            $settings = ClubMailboxNotificationSetting::for($club->id, $request->user()->id);
            $changedFrequency = $settings->email_frequency !== $validated['email_frequency'] || ! $settings->exists;
            $settings->fill([
                'in_app' => (bool) $validated['in_app'],
                'email_frequency' => $validated['email_frequency'],
            ]);
            if ($changedFrequency) {
                // Les e-mails déjà dans la boîte ne sont pas signalés après coup : seulement les suivants.
                $settings->last_emailed_message_id = (int) ClubMailboxMessage::query()->forClub($club->id)->max('id');
                $settings->last_emailed_at = null;
            }
            $settings->save();
        } else {
            $settings = ClubMailboxNotificationSetting::for($club->id, $request->user()->id);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'in_app' => (bool) $settings->in_app,
                'email_frequency' => $settings->email_frequency,
                'email' => $request->user()->email,
                'defaults' => [
                    'in_app' => (bool) config('bookyourcoach.mailbox.notify_in_app_default', true),
                    'email_frequency' => ClubMailboxNotificationSetting::defaultEmailFrequency(),
                ],
            ],
            'message' => $request->isMethod('put') ? 'Réglage enregistré.' : null,
        ]);
    }

    private function mailbox(Club $club): ?ClubMailbox
    {
        return ClubMailbox::query()
            ->where('club_id', $club->id)
            ->withCount('messages')
            ->withCount(['messages as unread_count' => fn ($q) => $q->whereNull('read_at')])
            ->first();
    }

    private function confirmed(ConfirmMailboxActionRequest $request): bool
    {
        return $this->confirmation->isValid(
            $request->user(),
            (string) $request->validated('confirmation_method'),
            $request->validated('password'),
            $request->validated('code'),
        );
    }

    private function confirmationRefused(ConfirmMailboxActionRequest $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $request->validated('confirmation_method') === MailboxActionConfirmation::METHOD_TOTP
                ? 'Code 2FA incorrect ou déjà utilisé.'
                : 'Mot de passe incorrect.',
            'data' => ['code' => 'MAILBOX_CONFIRMATION_INVALID'],
        ], 422);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'La boîte e-mail du club est réservée à ses responsables.',
        ], 403);
    }
}
