<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubMailbox\IndexClubMailboxMessagesRequest;
use App\Http\Resources\ClubMailboxMessageResource;
use App\Http\Resources\ClubMailboxMessageSummaryResource;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\ClubMailboxService;
use App\Services\Mailbox\ImapException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Boîte de réception de la boîte commune, en lecture (copie locale). Ouvrir un e-mail
 * le marque lu dans activibe seulement, jamais dans la boîte.
 */
class ClubMailboxMessageController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly ClubMailboxService $mailboxes,
    ) {}

    public function index(IndexClubMailboxMessagesRequest $request): JsonResponse
    {
        $mailbox = $this->mailbox($request);
        if ($mailbox instanceof JsonResponse) {
            return $mailbox;
        }

        $query = ClubMailboxMessage::query()
            ->forClub($mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id);

        $search = trim((string) $request->validated('q', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('subject', 'like', $like)
                    ->orWhere('from_email', 'like', $like)
                    ->orWhere('from_name', 'like', $like)
                    ->orWhere('snippet', 'like', $like);
            });
        }
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $page = (int) $request->validated('page', 1);
        $total = (clone $query)->count();
        $messages = $query
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->forPage($page, self::PER_PAGE)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'messages' => ClubMailboxMessageSummaryResource::collection($messages)->resolve($request),
                'total' => $total,
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'unread_count' => ClubMailboxMessage::query()->forClub($mailbox->club_id)
                    ->where('club_mailbox_id', $mailbox->id)->whereNull('read_at')->count(),
            ],
            'message' => null,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $mailbox = $this->mailbox($request);
        if ($mailbox instanceof JsonResponse) {
            return $mailbox;
        }

        $message = $this->message($mailbox, $id);
        if (! $message) {
            return $this->notFound();
        }

        if ($message->read_at === null) {
            $message->forceFill(['read_at' => now(), 'read_by_user_id' => $request->user()->id])->save();
        }

        return response()->json([
            'success' => true,
            'data' => (new ClubMailboxMessageResource($message))->resolve($request),
            'message' => null,
        ]);
    }

    public function attachment(Request $request, int $id, int $index): Response
    {
        $mailbox = $this->mailbox($request);
        if ($mailbox instanceof JsonResponse) {
            return $mailbox;
        }

        $message = $this->message($mailbox, $id);
        if (! $message) {
            return $this->notFound();
        }

        try {
            $result = $this->mailboxes->attachment($mailbox, $message, $index);
        } catch (ImapException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 502);
        }

        return match ($result['status']) {
            'ok' => response($result['content'], 200, [
                // Toujours un téléchargement, jamais un rendu dans le navigateur.
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => HeaderUtils::makeDisposition(
                    HeaderUtils::DISPOSITION_ATTACHMENT,
                    $name = str_replace(['/', '\\', "\r", "\n"], '_', $result['name']),
                    $this->asciiFallback($name),
                ),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ]),
            'too_large' => response()->json([
                'success' => false,
                'message' => 'Cette pièce jointe dépasse '.(int) round(config('bookyourcoach.mailbox.attachment_max_bytes') / 1048576).' Mo : ouvrez-la dans la boîte e-mail.',
            ], 413),
            'gone' => response()->json(['success' => false, 'message' => 'Cet e-mail n\'est plus dans la boîte.'], 404),
            default => response()->json(['success' => false, 'message' => 'Pièce jointe introuvable.'], 404),
        };
    }

    private function mailbox(Request $request): ClubMailbox|JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return response()->json([
                'success' => false,
                'message' => 'La boîte e-mail du club est réservée à ses responsables.',
            ], 403);
        }

        $mailbox = ClubMailbox::query()->where('club_id', $club->id)->first();
        if (! $mailbox) {
            return response()->json(['success' => false, 'message' => 'Aucune boîte connectée.'], 404);
        }

        return $mailbox;
    }

    private function message(ClubMailbox $mailbox, int $id): ?ClubMailboxMessage
    {
        return ClubMailboxMessage::query()
            ->forClub($mailbox->club_id)
            ->where('club_mailbox_id', $mailbox->id)
            ->whereKey($id)
            ->first();
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'E-mail introuvable.'], 404);
    }

    private function asciiFallback(string $name): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name) ?? '';

        return trim($ascii, ' _') !== '' ? $ascii : 'piece-jointe';
    }
}
