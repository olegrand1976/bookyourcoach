<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubMailbox\IndexClubMailboxMessagesRequest;
use App\Http\Requests\ClubMailbox\UpdateClubMailboxMessageRequest;
use App\Http\Resources\ClubMailboxMessageResource;
use App\Http\Resources\ClubMailboxMessageSummaryResource;
use App\Models\ClubMailbox;
use App\Models\ClubMailboxMessage;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\ClubMailboxCounters;
use App\Services\Mailbox\ClubMailboxService;
use App\Services\Mailbox\ImapException;
use App\Services\Mailbox\MailboxActionService;
use App\Services\Mailbox\MailboxFolderResolver;
use App\Services\Mailbox\MailboxSendService;
use App\Services\Mailbox\MailboxWorkflowException;
use App\Services\Mailbox\MailboxWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Boîte de réception de la boîte commune (copie locale). Ouvrir un e-mail le marque lu
 * dans activibe seulement ; « Marquer lu / non lu », « Archiver », « Déplacer » et
 * « Supprimer » (vers la corbeille) écrivent dans la boîte (lot 4). Statut, attribution,
 * note et rattachements restent dans activibe (lot 2).
 */
class ClubMailboxMessageController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly ClubMailboxService $mailboxes,
        private readonly MailboxWorkflowService $workflow,
        private readonly MailboxActionService $actions,
        private readonly MailboxSendService $sender,
        private readonly ClubMailboxCounters $counters,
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
                $q->whereLike('subject', $like)
                    ->orWhereLike('from_email', $like)
                    ->orWhereLike('from_name', $like)
                    ->orWhereLike('snippet', $like);
            });
        }
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }
        $status = $request->validated('status');
        if ($status === 'open') {
            $query->where('status', '!=', ClubMailboxMessage::STATUS_DONE);
        } elseif (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }
        match ($request->validated('assigned')) {
            'me' => $query->where('assigned_user_id', $request->user()->id),
            'none' => $query->whereNull('assigned_user_id'),
            default => null,
        };
        if ($request->boolean('linked')) {
            $query->where(fn ($q) => $q->whereNotNull('student_id')->orWhereNotNull('lesson_id'));
        }

        $page = (int) $request->validated('page', 1);
        $total = (clone $query)->count();
        $messages = $query
            ->with(['assignee:id,name', 'student:id,first_name,last_name,user_id', 'lesson:id,start_time'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->forPage($page, self::PER_PAGE)
            ->get();
        $counters = $this->counters->for($mailbox, $request->user());

        return response()->json([
            'success' => true,
            'data' => [
                'messages' => ClubMailboxMessageSummaryResource::collection($messages)->resolve($request),
                'total' => $total,
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'unread_count' => $counters['unread'],
                'counters' => $counters,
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

        return $this->detail($request, $mailbox, $message);
    }

    /**
     * Métier (lot 2) : statut, attribution, note, élève, cours. Cloisonné par club.
     */
    public function update(UpdateClubMailboxMessageRequest $request, int $id): JsonResponse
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
            $this->workflow->update($mailbox->club, $message, $request->user(), $request->changes());
        } catch (MailboxWorkflowException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => [$e->field => [$e->getMessage()]],
            ], 422);
        }

        return $this->detail($request, $mailbox, $message->fresh(), 'Enregistré.');
    }

    /** Marquer lu / non lu, dans la boîte (\Seen) et dans activibe. */
    public function seen(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['seen' => ['required', 'boolean']]);
        $mailbox = $this->mailbox($request);
        if ($mailbox instanceof JsonResponse) {
            return $mailbox;
        }
        $message = $this->message($mailbox, $id);
        if (! $message) {
            return $this->notFound();
        }

        try {
            $status = $this->actions->setSeen($mailbox, $message, $request->user(), (bool) $validated['seen']);
        } catch (ImapException $e) {
            return $this->imapFailed($e);
        }
        if ($status === MailboxActionService::GONE) {
            return $this->gone();
        }

        return response()->json([
            'success' => true,
            'data' => ['id' => $message->id, 'read' => $message->read_at !== null],
            'message' => $validated['seen'] ? 'Marqué comme lu dans la boîte.' : 'Marqué comme non lu dans la boîte.',
        ]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        return $this->moveTo($request, $id, MailboxFolderResolver::ARCHIVE, null);
    }

    /** Supprimer = déplacer vers la corbeille de la boîte, jamais de suppression définitive. */
    public function trash(Request $request, int $id): JsonResponse
    {
        return $this->moveTo($request, $id, MailboxFolderResolver::TRASH, null);
    }

    public function move(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['folder' => ['required', 'string', 'max:255']]);

        return $this->moveTo($request, $id, null, (string) $validated['folder']);
    }

    /** Destinataires et sujet proposés pour répondre, répondre à tous ou transférer. */
    public function draft(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['kind' => ['required', 'string', 'in:reply,reply_all,forward']]);
        $mailbox = $this->mailbox($request);
        if ($mailbox instanceof JsonResponse) {
            return $mailbox;
        }
        $message = $this->message($mailbox, $id);
        if (! $message) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'data' => $this->sender->draft($mailbox, $message, (string) $validated['kind']) + [
                'has_attachments' => ! empty($message->attachments),
            ],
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
            'gone' => $this->gone(),
            default => response()->json(['success' => false, 'message' => 'Pièce jointe introuvable.'], 404),
        };
    }

    private function moveTo(Request $request, int $id, ?string $role, ?string $path): JsonResponse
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
            $result = $this->actions->move($mailbox, $message, $request->user(), $role, $path);
        } catch (ImapException $e) {
            return $this->imapFailed($e);
        }

        $folder = (string) ($result['folder'] ?? '');

        return match ($result['status']) {
            MailboxActionService::OK => response()->json([
                'success' => true,
                'data' => ['id' => $id, 'folder' => $folder],
                'message' => match ($role) {
                    MailboxFolderResolver::TRASH => 'E-mail placé dans la corbeille de la boîte (« '.$folder.' »).',
                    MailboxFolderResolver::ARCHIVE => 'E-mail archivé dans la boîte (« '.$folder.' »).',
                    default => 'E-mail déplacé vers « '.$folder.' ».',
                },
            ]),
            MailboxActionService::GONE => $this->gone(),
            MailboxActionService::BUSY => response()->json([
                'success' => false,
                'message' => 'Une synchronisation est en cours : réessayez dans un instant.',
            ], 409),
            default => response()->json([
                'success' => false,
                'message' => match ($role) {
                    MailboxFolderResolver::TRASH => 'Corbeille introuvable dans la boîte : rien n\'a été supprimé.',
                    MailboxFolderResolver::ARCHIVE => 'Dossier d\'archives introuvable dans la boîte : choisissez un dossier avec « Déplacer ».',
                    default => 'Dossier introuvable dans la boîte.',
                },
                'data' => ['code' => 'MAILBOX_FOLDER_NOT_FOUND'],
            ], 422),
        };
    }

    private function detail(Request $request, ClubMailbox $mailbox, ClubMailboxMessage $message, ?string $notice = null): JsonResponse
    {
        $message->load([
            'assignee:id,name',
            'student:id,first_name,last_name,user_id',
            'lesson' => fn ($q) => $q->with(['teacher.user:id,name', 'student:id,first_name,last_name,user_id', 'courseType:id,name']),
            'sentMessages.user:id,name',
        ]);

        $emails = array_merge([$message->from_email], array_column($message->reply_to_addresses ?? [], 'email'));
        $suggested = $message->student_id === null
            ? $this->workflow->suggestStudents($mailbox->club, $emails)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->all()
            : [];

        return response()->json([
            'success' => true,
            'data' => (new ClubMailboxMessageResource($message))->resolve($request) + ['suggested_students' => $suggested],
            'message' => $notice,
        ]);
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
        $mailbox->setRelation('club', $club);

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

    private function imapFailed(ImapException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'data' => ['code' => 'MAILBOX_IMAP_FAILED', 'kind' => $e->kind],
        ], $e->kind === ImapException::UNSUPPORTED ? 422 : 502);
    }

    private function gone(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Cet e-mail n\'est plus dans la boîte.'], 404);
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
