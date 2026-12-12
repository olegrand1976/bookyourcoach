<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyPlanningCompactionRequest;
use App\Http\Requests\PlanningCompactionDateRequest;
use App\Http\Requests\RecomputePlanningCompactionRequest;
use App\Http\Resources\PlanningCompactionProposalResource;
use App\Models\PlanningCompactionProposal;
use App\Services\LessonCalendarDate;
use App\Services\PlanningCompactionException;
use App\Services\PlanningCompactionService;
use Illuminate\Http\JsonResponse;

/**
 * Proposition de planning de la veille (planning du club) : voir, recalculer (plafond du club), appliquer.
 * Tout est limité au club de l'utilisateur connecté.
 */
class ClubPlanningCompactionController extends Controller
{
    public function __construct(private readonly PlanningCompactionService $service) {}

    public function show(PlanningCompactionDateRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        $proposal = PlanningCompactionProposal::query()
            ->where('club_id', $club->id)
            ->whereDate('lesson_date', $date)
            ->first();

        // Jour à venir sans proposition encore calculée : calcul à la demande (rien n'est envoyé ni modifié).
        if (! $proposal && $date > now(LessonCalendarDate::timezone())->toDateString()) {
            $proposal = $this->service->propose($club, $date);
        }

        return response()->json([
            'success' => true,
            'data' => $proposal ? new PlanningCompactionProposalResource($proposal) : null,
            'max_changes' => (int) $club->planning_compaction_max_changes,
            'message' => null,
        ]);
    }

    public function recompute(RecomputePlanningCompactionRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        if ($request->has('max_changes')) {
            $club->planning_compaction_max_changes = (int) $request->validated('max_changes');
            $club->save();
        }
        if ($date <= now(LessonCalendarDate::timezone())->toDateString()) {
            return response()->json(['success' => false, 'message' => 'Seuls les jours à venir peuvent être recalculés.'], 422);
        }

        $proposal = $this->service->propose($club, $date);

        return response()->json([
            'success' => true,
            'data' => new PlanningCompactionProposalResource($proposal),
            'max_changes' => (int) $club->planning_compaction_max_changes,
            'message' => in_array($proposal->status, [PlanningCompactionProposal::STATUS_APPLIED, PlanningCompactionProposal::STATUS_PARTIALLY_APPLIED], true)
                ? 'Proposition déjà appliquée : elle n’est plus recalculée.'
                : 'Proposition recalculée.',
        ]);
    }

    public function apply(ApplyPlanningCompactionRequest $request, string $date): JsonResponse
    {
        $club = $request->user()->getFirstClub();
        $proposal = PlanningCompactionProposal::query()
            ->where('club_id', $club->id)
            ->whereDate('lesson_date', $date)
            ->first();
        if (! $proposal) {
            return response()->json(['success' => false, 'message' => 'Aucune proposition pour ce jour.'], 404);
        }

        try {
            $result = $this->service->apply($proposal, $request->user(), $request->validated('groups'));
        } catch (PlanningCompactionException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getCode() ?: 422);
        }

        return response()->json([
            'success' => true,
            'data' => new PlanningCompactionProposalResource($proposal->fresh()),
            'message' => $result['applied'].' cours ont changé de moniteur.',
        ]);
    }
}
