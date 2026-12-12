<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyPlanningCompactionRequest;
use App\Http\Requests\PlanningCompactionDateRequest;
use App\Http\Requests\RecomputePlanningCompactionRequest;
use App\Http\Requests\RejectPlanningCompactionRequest;
use App\Http\Resources\PlanningCompactionProposalResource;
use App\Models\Club;
use App\Models\PlanningCompactionProposal;
use App\Services\LessonCalendarDate;
use App\Services\PlanningCompactionException;
use App\Services\PlanningCompactionService;
use Illuminate\Http\JsonResponse;

/**
 * Proposition de planning d'un jour (page de validation du club) : voir, valider ou refuser chaque changement,
 * régler le plafond et recalculer. Tout est limité au club de l'utilisateur connecté.
 */
class ClubPlanningCompactionController extends Controller
{
    public function __construct(private readonly PlanningCompactionService $service) {}

    public function show(PlanningCompactionDateRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        // Jour à venir dont les cours n'ont pas commencé : proposition recalculée sur le planning actuel.
        $proposal = $this->isOpen($club, $date)
            ? $this->service->propose($club, $date)
            : $this->find($club, $date);

        return $this->respond($club, $proposal);
    }

    public function recompute(RecomputePlanningCompactionRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        if ($request->has('max_changes')) {
            $club->planning_compaction_max_changes = (int) $request->validated('max_changes');
            $club->save();
        }
        if (! $this->isOpen($club, $date)) {
            return response()->json(['success' => false, 'message' => 'Les cours de ce jour ont commencé ou sont passés.'], 422);
        }
        $proposal = $this->service->propose($club, $date);
        $proposal = $this->service->refreshSeenByClub($proposal);

        return $this->respond($club, $proposal, 'Proposition recalculée.');
    }

    public function apply(ApplyPlanningCompactionRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        $proposal = $this->find($club, $date);
        if (! $proposal) {
            return response()->json(['success' => false, 'message' => 'Aucune proposition pour ce jour.'], 404);
        }

        try {
            $result = $this->service->apply($proposal, $request->user(), $request->validated('groups'));
        } catch (PlanningCompactionException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getCode() ?: 422);
        }

        $message = $result['applied'] > 1
            ? $result['applied'].' cours ont changé de moniteur.'
            : 'Le cours a changé de moniteur.';
        if ($result['notified'] > 0) {
            $message .= ' Les rappels étant déjà partis, les moniteurs et élèves concernés ont reçu leur programme à jour.';
        }

        return $this->respond($club, $this->find($club, $date), $message);
    }

    public function reject(RejectPlanningCompactionRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        $proposal = $this->find($club, $date);
        if (! $proposal) {
            return response()->json(['success' => false, 'message' => 'Aucune proposition pour ce jour.'], 404);
        }

        try {
            $this->service->reject($proposal, (int) $request->validated('group'));
        } catch (PlanningCompactionException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getCode() ?: 422);
        }

        return $this->respond($club, $this->find($club, $date), 'Changement refusé : il ne sera plus proposé pour ce jour.');
    }

    private function find(Club $club, string $date): ?PlanningCompactionProposal
    {
        return PlanningCompactionProposal::query()
            ->where('club_id', $club->id)
            ->whereDate('lesson_date', $date)
            ->first();
    }

    /** Proposition encore utile : jour à venir, ou aujourd'hui avant le premier cours. */
    private function isOpen(Club $club, string $date): bool
    {
        $today = now(LessonCalendarDate::timezone())->toDateString();
        if ($date > $today) {
            return true;
        }
        if ($date < $today) {
            return false;
        }
        $first = $this->service->firstLessonStart($club, $date);

        return $first === null || now()->lessThan($first);
    }

    private function respond(Club $club, ?PlanningCompactionProposal $proposal, ?string $message = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $proposal ? new PlanningCompactionProposalResource($proposal) : null,
            'max_changes' => (int) $club->planning_compaction_max_changes,
            'message' => $message,
        ]);
    }
}
