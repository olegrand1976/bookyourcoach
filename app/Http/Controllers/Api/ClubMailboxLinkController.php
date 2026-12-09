<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClubMailboxLessonResource;
use App\Services\Mailbox\ClubMailboxAccess;
use App\Services\Mailbox\MailboxWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Listes pour le métier d'un e-mail (lot 2) : responsables à qui l'attribuer, élèves et
 * cours du club à y rattacher. Toujours cloisonné par le club du responsable connecté.
 */
class ClubMailboxLinkController extends Controller
{
    public function __construct(
        private readonly ClubMailboxAccess $access,
        private readonly MailboxWorkflowService $workflow,
    ) {}

    public function assignees(Request $request): JsonResponse
    {
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        return response()->json([
            'success' => true,
            'data' => $this->workflow->assignees($club)->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'is_me' => $u->id === $request->user()->id,
            ])->values()->all(),
            'message' => null,
        ]);
    }

    public function students(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        return response()->json([
            'success' => true,
            'data' => $this->workflow->searchStudents($club, (string) $validated['q'])->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name ?: ($s->user?->name ?? 'Élève'),
            ])->values()->all(),
            'message' => null,
        ]);
    }

    public function lessons(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $club = $this->access->adminClub($request->user());
        if (! $club) {
            return $this->forbidden();
        }

        $lessons = $this->workflow->searchLessons(
            $club,
            isset($validated['student_id']) ? (int) $validated['student_id'] : null,
            $validated['date'] ?? null,
        );

        return response()->json([
            'success' => true,
            'data' => ClubMailboxLessonResource::collection($lessons)->resolve($request),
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
