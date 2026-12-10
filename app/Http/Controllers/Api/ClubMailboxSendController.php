<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubMailbox\SendClubMailboxMessageRequest;
use App\Http\Resources\ClubMailboxSentMessageResource;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Models\ClubMailboxSentMessage;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\MailboxSendException;
use App\Services\Mailbox\MailboxSendService;
use App\Services\Mailbox\SmtpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Envoi par la boîte commune du club (lot 3) et journal des envois. Responsables du
 * club seulement ; plafonds de fréquence sur la route (par responsable et par club).
 */
class ClubMailboxSendController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly MailboxSendService $sender,
    ) {}

    public function send(SendClubMailboxMessageRequest $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }
        $mailbox = ClubMailbox::query()->where('club_id', $club->id)->first();
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        $source = null;
        if ($request->validated('source_message_id') !== null) {
            $source = ClubMailboxMessage::query()
                ->forClub($club->id)
                ->where('club_mailbox_id', $mailbox->id)
                ->whereKey((int) $request->validated('source_message_id'))
                ->first();
            if (! $source) {
                return response()->json(['success' => false, 'message' => 'E-mail d\'origine introuvable.'], 404);
            }
        }

        try {
            $sent = $this->sender->send($club, $mailbox, $request->user(), $source, $request->sendInput(), $request->uploads());
        } catch (MailboxSendException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        } catch (SmtpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => ['code' => 'MAILBOX_SEND_FAILED', 'kind' => $e->kind],
            ], 502);
        } catch (ImapException $e) {
            // Lecture des pièces de l'original (transfert) impossible : rien n'est parti.
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => ['code' => 'MAILBOX_IMAP_FAILED', 'kind' => $e->kind],
            ], 502);
        }

        $sent->load('user:id,name');

        return response()->json([
            'success' => true,
            'data' => (new ClubMailboxSentMessageResource($sent))->resolve($request),
            'message' => $sent->copied_to_sent
                ? 'Message envoyé depuis '.$mailbox->email_address.'.'
                : 'Message envoyé depuis '.$mailbox->email_address.', mais sa copie n\'a pas pu être déposée dans le dossier « Envoyés » de la boîte.',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }
        $mailbox = ClubMailbox::query()->where('club_id', $club->id)->first();
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        $query = ClubMailboxSentMessage::query()->forClub($club->id)->where('club_mailbox_id', $mailbox->id);
        $page = (int) ($validated['page'] ?? 1);
        $total = (clone $query)->count();
        $rows = $query->with('user:id,name')->orderByDesc('sent_at')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'sent' => ClubMailboxSentMessageResource::collection($rows)->resolve($request),
                'total' => $total,
                'page' => $page,
                'per_page' => self::PER_PAGE,
            ],
            'message' => null,
        ]);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'La boîte e-mail du club est réservée à ses responsables.',
        ], 403);
    }
}
