<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubMailbox\ConfirmMailboxActionRequest;
use App\Http\Requests\ClubMailbox\ConnectClubMailboxRequest;
use App\Http\Resources\ClubMailboxResource;
use App\Models\Club;
use App\Models\ClubMailbox;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\ClubMailboxService;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\MailboxActionConfirmation;
use App\Services\Mailbox\MailboxSyncReport;
use App\Services\Mailbox\MailboxSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
