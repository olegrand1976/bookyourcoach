<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanningLessonResource;
use App\Models\Lesson;
use App\Models\User;
use App\Models\Teacher;
use App\Models\SubscriptionInstance;
use App\Models\SubscriptionRecurringSlot;
use App\Models\ClubOpenSlot;
use App\Notifications\LessonBookedNotification;
use App\Notifications\LessonCancelledNotification;
use App\Services\LessonActionLogService;
use App\Services\LessonBookingNotificationService;
use App\Services\LessonCancellationAudit;
use App\Services\ClubClosureDayService;
use App\Services\LessonDeletionService;
use App\Services\LessonMovementHistoryService;
use App\Services\SubscriptionRecurringSlotRelocationService;
use App\Models\LessonActionLog;
use App\Models\LessonMovementHistory;
use App\Jobs\SendLessonReminderJob;
use App\Jobs\ProcessLessonPostCreationJob;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

/**
 * @OA\Tag(
 *     name="Lessons",
 *     description="Gestion des cours et réservations"
 * )
 */
class LessonController extends Controller
{
    public function __construct(
        private readonly LessonDeletionService $lessonDeletionService,
        private readonly LessonActionLogService $lessonActionLogService,
        private readonly SubscriptionRecurringSlotRelocationService $recurringSlotRelocationService,
        private readonly LessonMovementHistoryService $lessonMovementHistoryService,
    ) {}

    /**
     * @OA\Get(
     *     path="/api/lessons",
     *     summary="Liste des cours",
     *     description="Récupère la liste des cours selon le rôle de l'utilisateur",
     *     operationId="getLessons",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         description="Filtrer par statut",
     *         required=false,
     *         @OA\Schema(type="string", enum={"pending", "confirmed", "completed", "cancelled"})
     *     ),
     *     @OA\Parameter(
     *         name="date_from",
     *         in="query",
     *         description="Date de début de période",
     *         required=false,
     *         @OA\Schema(type="string", format="date")
     *     ),
     *     @OA\Parameter(
     *         name="date_to",
     *         in="query",
     *         description="Date de fin de période",
     *         required=false,
     *         @OA\Schema(type="string", format="date")
     *     ),
     *     @OA\Parameter(
     *         name="limit",
     *         in="query",
     *         description="Nombre maximum de cours à retourner (défaut: 50)",
     *         required=false,
     *         @OA\Schema(type="integer", default=50)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Liste des cours récupérée avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/Lesson")
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Non autorisé"
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $t0 = microtime(true);
        try {
            $user = Auth::user();
            $isPlanningContext = $request->get('context') === 'planning';

            // Cache one-shot : Schema::hasColumn à chaque hit était coûteux
            static $hasColorColumn = null;
            if ($hasColorColumn === null) {
                $hasColorColumn = \Illuminate\Support\Facades\Schema::hasColumn('teachers', 'color');
            }
            $teacherColumns = $hasColorColumn ? 'id,user_id,color' : 'id,user_id';

            $eager = $isPlanningContext
                ? [
                    "teacher:{$teacherColumns}",
                    'teacher.user:id,name',
                    'student:id,user_id,first_name,last_name,phone',
                    'student.user:id,name,phone',
                    // IDs seuls (badge 📋) — sans templates ni remaining_* 
                    'student.subscriptionInstances' => function ($query) {
                        $query->select('subscription_instances.id')
                              ->where('status', 'active')
                              ->where('expires_at', '>=', now())
                              ->whereHas('subscription');
                    },
                    'students:id,user_id,first_name,last_name,phone',
                    'students.user:id,name,phone',
                    'students.subscriptionInstances' => function ($query) {
                        $query->select('subscription_instances.id')
                              ->where('status', 'active')
                              ->where('expires_at', '>=', now())
                              ->whereHas('subscription');
                    },
                    'courseType:id,name',
                    'subscriptionInstances' => function ($q) {
                        $q->select('subscription_instances.id');
                    },
                    'lessonRecurringSlot:id,lesson_id,recurring_slot_id',
                    // Qui/quand pour cartes annulées / soft-deleted (placeholders série)
                    'cancelledByUser:id,name',
                ]
                : [
                    "teacher:{$teacherColumns}",
                    'teacher.user:id,name,email',
                    'student:id,user_id,first_name,last_name,phone',
                    'student.user:id,name,email,phone',
                    'student.subscriptionInstances' => function ($query) {
                        $query->where('status', 'active')
                              ->where('expires_at', '>=', now())
                              ->whereHas('subscription')
                              ->with(['subscription.template']);
                    },
                    'students:id,user_id,first_name,last_name,phone',
                    'students.user:id,name,email,phone',
                    'courseType:id,name',
                    'location:id,name',
                    'club:id,name,email,phone',
                    'subscriptionInstances' => function ($query) {
                        $query->whereHas('subscription')
                              ->with(['subscription.template']);
                    },
                    'lessonRecurringSlot:id,lesson_id,recurring_slot_id',
                ];

            $query = Lesson::select('lessons.id', 'lessons.teacher_id', 'lessons.student_id', 'lessons.course_type_id',
                                   'lessons.location_id', 'lessons.club_id', 'lessons.start_time', 'lessons.end_time',
                                   'lessons.status', 'lessons.price', 'lessons.notes', 'lessons.created_at', 'lessons.updated_at',
                                   'lessons.est_legacy', 'lessons.deduct_from_subscription',
                                   'lessons.cancelled_at', 'lessons.cancelled_by_user_id', 'lessons.cancelled_by_role',
                                   // Annulation : déduite ou non de l'abonnement (tag « Déduit / Non déduit »)
                                   'lessons.cancellation_reason', 'lessons.cancellation_count_in_subscription',
                                   'lessons.cancellation_certificate_status',
                                   'lessons.deleted_at')
                ->with($eager);

            $this->applyLessonAccessScope($query, $user);

            // Planning club : inclure annulés + soft-deleted (carte « Annulé/Supprimé » vs placeholder trompeur).
            // Enseignant / autres contextes club : exclure les annulés pour libérer la plage.
            // L'historique élève inclut les annulés (StudentController::history, getLessonHistory)
            $includeInactiveForClubPlanning = $isPlanningContext && $user->role === 'club';
            // Club : l'historique complet des cours (include_cancelled=1) liste aussi les annulés (pas les supprimés).
            $includeCancelledForClub = $user->role === 'club' && $request->boolean('include_cancelled');
            if ($includeInactiveForClubPlanning) {
                $query->withTrashed();
            } elseif (in_array($user->role, ['club', 'teacher'], true) && ! $includeCancelledForClub) {
                $query->where('status', '!=', 'cancelled');
            }

            // Enseignant : masquer aussi les cours sur un jour de fermeture club (le club les garde pour la grille).
            if ($user->role === 'teacher') {
                app(ClubClosureDayService::class)->excludeClosedDaysFromQuery($query);
            }

            // Élève : masquer les jours fermés (planning actif via GET /lessons).
            if ($user->role === 'student') {
                app(ClubClosureDayService::class)->excludeClosedDaysFromQuery($query);
            }

            // Filtres optionnels
            if ($request->filled('teacher_id') && $user->role === 'club') {
                $query->where('teacher_id', (int) $request->teacher_id);
            }

            if ($request->filled('student_id') && $user->role === 'club') {
                $studentId = (int) $request->student_id;
                $query->where(function ($q) use ($studentId) {
                    $q->where('student_id', $studentId)
                        ->orWhereHas('students', fn ($sq) => $sq->where('students.id', $studentId));
                });
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Gérer le filtre de période si fourni
            if ($request->has('period')) {
                $period = $request->get('period');
                $now = now();
                $dateFrom = null;
                $dateTo = null;

                switch ($period) {
                    case '7days':
                        $dateFrom = $now->copy()->startOfDay();
                        $dateTo = $now->copy()->addDays(7)->endOfDay();
                        break;
                    case '15days':
                        $dateFrom = $now->copy()->startOfDay();
                        $dateTo = $now->copy()->addDays(15)->endOfDay();
                        break;
                    case 'previous_month':
                        $dateFrom = $now->copy()->subMonth()->startOfMonth()->startOfDay();
                        $dateTo = $now->copy()->subMonth()->endOfMonth()->endOfDay();
                        break;
                    case 'current_month':
                        $dateFrom = $now->copy()->startOfMonth()->startOfDay();
                        $dateTo = $now->copy()->endOfMonth()->endOfDay();
                        break;
                    case 'next_month':
                        $dateFrom = $now->copy()->addMonth()->startOfMonth()->startOfDay();
                        $dateTo = $now->copy()->addMonth()->endOfMonth()->endOfDay();
                        break;
                }

                if ($dateFrom && $dateTo) {
                    $query->whereBetween('start_time', [$dateFrom, $dateTo]);
                }
            } elseif ($request->has('date_from') || $request->has('date_to')) {
                // whereBetween datetime pour utiliser l'index (club_id, start_time)
                if ($request->has('date_from')) {
                    $query->where('start_time', '>=', $request->date_from.' 00:00:00');
                }

                if ($request->has('date_to')) {
                    $query->where('start_time', '<=', $request->date_to.' 23:59:59');
                }
            } else {
                // Par défaut: filtrer sur les 7 prochains jours si aucune période spécifiée
                $now = now();
                $query->whereBetween('start_time', [
                    $now->copy()->startOfDay(),
                    $now->copy()->addDays(7)->endOfDay(),
                ]);
            }

            $hasDateRange = $request->has('date_from') && $request->has('date_to');
            $offset = max((int) $request->get('offset', 0), 0);
            $wantsPaginationMeta = $request->has('offset') || $request->has('limit');

            $limit = min(max((int) $request->get('limit', 50), 1), 500);
            $dateRangeCap = 10000;

            // Planning + plage date : pas de count() inutile (double scan)
            $total = 0;
            if (! ($isPlanningContext && $hasDateRange && ! $wantsPaginationMeta)) {
                $total = $query->count();
            }

            $orderDirection = $request->get('order', 'asc');
            $lessonsQuery = $query->orderBy('start_time', $orderDirection);

            if ($hasDateRange) {
                if ($request->has('limit')) {
                    $limit = min(max((int) $request->get('limit'), 1), $dateRangeCap);
                    $lessonsQuery->offset($offset)->limit($limit);
                } elseif ($offset > 0) {
                    $lessonsQuery->offset($offset)->limit($dateRangeCap);
                } else {
                    $lessonsQuery->limit($dateRangeCap);
                }
                if ($total === 0 && ! $wantsPaginationMeta) {
                    $limit = $dateRangeCap;
                } elseif (! $request->has('limit')) {
                    $limit = min($total > 0 ? $total : 1, $dateRangeCap);
                }
            } else {
                $limit = min(max((int) $request->get('limit', 50), 1), 500);
                $lessonsQuery->offset($offset)->limit($limit);
            }

            $lessons = $lessonsQuery->get()
                ->makeHidden(['teacher_name', 'student_name', 'duration', 'title']);

            if ($user->role === 'club') {
                app(ClubClosureDayService::class)->flagLessonsOnClosureDays($lessons);
            }

            if ($isPlanningContext) {
                // Couper les appends remaining_* (1–2 SQL / instance à la sérialisation)
                $stripAppends = static function ($instances): void {
                    if ($instances) {
                        $instances->each->setAppends([]);
                    }
                };
                $lessons->each(function (Lesson $lesson) use ($stripAppends) {
                    if ($lesson->relationLoaded('subscriptionInstances')) {
                        $stripAppends($lesson->subscriptionInstances);
                    }
                    if ($lesson->relationLoaded('student') && $lesson->student?->relationLoaded('subscriptionInstances')) {
                        $stripAppends($lesson->student->subscriptionInstances);
                    }
                    if ($lesson->relationLoaded('students')) {
                        foreach ($lesson->students as $student) {
                            if ($student->relationLoaded('subscriptionInstances')) {
                                $stripAppends($student->subscriptionInstances);
                            }
                        }
                    }
                });

                $payload = PlanningLessonResource::collection($lessons)->resolve();
            } else {
                $payload = $lessons;
            }

            $response = [
                'success' => true,
                'data' => $payload,
            ];

            if ($wantsPaginationMeta) {
                if ($total === 0 && $hasDateRange) {
                    $total = count($lessons) + $offset;
                }
                $perPage = max($limit, 1);
                $response['pagination'] = [
                    'total' => $total,
                    'per_page' => $perPage,
                    'current_page' => (int) floor($offset / $perPage) + 1,
                    'last_page' => (int) max(1, (int) ceil($total / $perPage)),
                    'from' => $total > 0 ? $offset + 1 : 0,
                    'to' => min($offset + $perPage, $total),
                ];
            }

            Log::info('[perf] LessonController::index', [
                'context' => $isPlanningContext ? 'planning' : 'default',
                'count' => count($lessons),
                'ms' => (int) round((microtime(true) - $t0) * 1000),
            ]);

            return response()->json($response);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des cours',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/lessons",
     *     summary="Créer un nouveau cours",
     *     description="Crée une nouvelle réservation de cours",
     *     operationId="createLesson",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"teacher_id", "course_type_id", "scheduled_at"},
     *             @OA\Property(property="teacher_id", type="integer", example=1),
     *             @OA\Property(property="course_type_id", type="integer", example=1),
     *             @OA\Property(property="location_id", type="integer", example=1),
     *             @OA\Property(property="scheduled_at", type="string", format="datetime", example="2025-08-15 14:00:00"),
     *             @OA\Property(property="duration", type="integer", example=60),
     *             @OA\Property(property="price", type="number", format="float", example=50.00),
     *             @OA\Property(property="notes", type="string", example="Premier cours de dressage")
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Cours créé avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="data", ref="#/components/schemas/Lesson"),
     *             @OA\Property(property="message", type="string", example="Cours créé avec succès")
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Erreur de validation"
     *     )
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $t0 = microtime(true);
        try {
            Log::info('📥 [LessonController::store] Requête reçue', [
                'student_id' => $request->input('student_id'),
                'recurring_interval' => $request->input('recurring_interval'),
                'deduct_from_subscription' => $request->input('deduct_from_subscription'),
            ]);
            $user = Auth::user();

            // Validation de base - permettre les dates dans le passé pour l'encodage rétroactif
            $validated = $request->validate([
                'teacher_id' => 'required|exists:teachers,id',
                'course_type_id' => 'required|exists:course_types,id',
                'location_id' => 'nullable|exists:locations,id',
                'start_time' => 'required|date', // Permettre toutes les dates (passé et futur)
                'duration' => 'nullable|integer|min:15|max:180',
                'price' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:1000',
                // Champs pour le calcul des commissions
                'est_legacy' => 'nullable|boolean',      // false = DCL (Déclaré), true = NDCL (Non Déclaré)
                'date_paiement' => 'nullable|date',      // Date de paiement (détermine le mois de commission)
                'montant' => 'nullable|numeric|min:0',   // Montant réellement payé (peut différer de price)
                // Déduction d'abonnement (par défaut true)
                'deduct_from_subscription' => 'nullable|boolean',
                // Intervalle de récurrence (0 = pas de récurrence, 1 = chaque semaine, 2 = toutes les 2 semaines, etc.)
                'recurring_interval' => 'nullable|integer|min:0|max:52',
            ]);

            // 🔒 Validation : vérifier que la durée correspond au type de cours sélectionné
            $courseType = \App\Models\CourseType::find($validated['course_type_id']);
            if ($courseType && $courseType->duration_minutes) {
                // Si une durée est fournie, elle doit correspondre à celle du type de cours
                if (isset($validated['duration']) && $validated['duration'] != $courseType->duration_minutes) {
                    return response()->json([
                        'success' => false,
                        'message' => "La durée du cours ({$validated['duration']} min) ne correspond pas à celle du type de cours sélectionné ({$courseType->duration_minutes} min). Veuillez sélectionner le bon type de cours.",
                        'errors' => [
                            'duration' => ["La durée doit être de {$courseType->duration_minutes} minutes pour le type de cours '{$courseType->name}'"]
                        ]
                    ], 422);
                }
                // Si aucune durée n'est fournie, utiliser celle du type de cours
                if (!isset($validated['duration'])) {
                    $validated['duration'] = $courseType->duration_minutes;
                }
            }

            // Vérifications spécifiques selon le rôle
            if ($user->role === 'club') {
                // Pour les clubs, vérifier que le teacher appartient au club
                $club = $user->getFirstClub();
                if ($club) {
                    $teacher = Teacher::find($validated['teacher_id']);
                    if (!$teacher || !$teacher->clubs()->where('clubs.id', $club->id)->exists()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'L\'enseignant sélectionné n\'appartient pas à votre club'
                        ], 422);
                    }
                    
                    // 🔧 CORRECTION : Ajouter automatiquement le club_id
                    $validated['club_id'] = $club->id;
                }
                // Pour les clubs, student_id peut être fourni
                $validated = array_merge($validated, $request->validate([
                    'student_id' => 'nullable|exists:students,id'
                ]));

                // 🔒 Cloisonnement : l'élève doit être inscrit dans le club.
                if ($club && ! empty($validated['student_id'])
                    && ! \App\Support\ClubMembership::studentBelongsToClub((int) $validated['student_id'], $club->id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'L\'élève sélectionné n\'est pas inscrit dans votre club'
                    ], 422);
                }
            } elseif ($user->role === 'teacher') {
                $validated = array_merge($validated, $request->validate([
                    'student_id' => 'nullable|exists:students,id'
                ]));

                // 🔒 Un enseignant ne crée que ses propres cours, pour un élève d'un de ses clubs.
                $ownTeacher = $user->teacher;
                if (! $ownTeacher || (int) $validated['teacher_id'] !== (int) $ownTeacher->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Vous ne pouvez créer un cours que pour vous-même'
                    ], 403);
                }

                $teacherClubIds = DB::table('club_teachers')
                    ->where('teacher_id', $ownTeacher->id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->pluck('club_id');

                if (! empty($validated['student_id'])) {
                    $sharedClubId = \App\Support\ClubMembership::firstSharedClub((int) $validated['student_id'], $teacherClubIds);
                    if (! $sharedClubId) {
                        return response()->json([
                            'success' => false,
                            'message' => 'L\'élève sélectionné n\'est pas inscrit dans un de vos clubs'
                        ], 422);
                    }
                    $validated['club_id'] = $sharedClubId;
                } elseif ($teacherClubIds->isNotEmpty()) {
                    $validated['club_id'] = $teacherClubIds->first();
                }

                // Montants et rattachement de paie : fixés par le club, jamais par l'enseignant.
                unset($validated['price'], $validated['montant'], $validated['date_paiement'], $validated['est_legacy']);
            } elseif ($user->isAdmin()) {
                // Pour les admins, student_id peut être fourni
                $validated = array_merge($validated, $request->validate([
                    'student_id' => 'nullable|exists:students,id'
                ]));
            } else {
                // Les élèves réservent depuis leur espace (/student/bookings), avec les
                // contrôles d'inscription au club et d'annulation.
                return response()->json([
                    'success' => false,
                    'message' => 'Accès non autorisé'
                ], 403);
            }

            // ✅ Définir le statut selon le rôle
            // Les clubs confirment automatiquement leurs cours (ils gèrent le planning)
            // Les élèves créent des cours "en attente" (nécessitent validation)
            if ($user->role === 'club' || $user->role === 'teacher') {
                $validated['status'] = 'confirmed';
            } else {
                $validated['status'] = 'pending';
            }

            // Calculer end_time si duration est fourni
            if (isset($validated['duration'])) {
                $startTime = \Carbon\Carbon::parse($validated['start_time']);
                $validated['end_time'] = $startTime->copy()->addMinutes($validated['duration'])->format('Y-m-d H:i:s');
            } else {
                // Durée par défaut de 60 minutes si non fournie
                $startTime = \Carbon\Carbon::parse($validated['start_time']);
                $validated['end_time'] = $startTime->copy()->addMinutes(60)->format('Y-m-d H:i:s');
                $validated['duration'] = 60;
            }

            // Vérifier qu'un élève n'est pas déjà inscrit à la même heure
            if (isset($validated['student_id']) && $validated['student_id']) {
                $this->checkStudentTimeConflict($validated['student_id'], $validated['start_time']);
            }

            // Vérifier la capacité du créneau si c'est pour un club
            if ($user->role === 'club') {
                $club = $user->getFirstClub();
                if ($club) {
                    // Calculer le nombre d'élèves du nouveau cours (au moins 1 si student_id est défini)
                    $newLessonStudentCount = 0;
                    if (isset($validated['student_id']) && $validated['student_id']) {
                        $newLessonStudentCount = 1;
                    }
                    // TODO: Si support de student_ids (array) dans le futur, ajouter le count ici
                    
                    $this->checkSlotCapacity($validated['start_time'], $club->id, $validated['teacher_id'], $newLessonStudentCount, $validated);
                }
            }

            // 💰 CORRECTION : Utiliser automatiquement le prix du CourseType si aucun prix n'est fourni
            if (!isset($validated['price']) || $validated['price'] === null || $validated['price'] == 0) {
                $courseType = \App\Models\CourseType::find($validated['course_type_id']);
                if ($courseType && $courseType->price) {
                    $validated['price'] = $courseType->price;
                    Log::info("💰 Prix automatique depuis CourseType", [
                        'course_type_id' => $courseType->id,
                        'course_type_name' => $courseType->name,
                        'price' => $courseType->price
                    ]);
                } else {
                    // Si le CourseType n'a pas de prix, essayer de récupérer depuis les discipline_settings du club
                    if ($user->role === 'club') {
                        $club = $user->getFirstClub();
                        if ($club && $courseType && $courseType->discipline_id) {
                            $disciplineSettings = $club->discipline_settings ?? [];
                            if (is_string($disciplineSettings)) {
                                $disciplineSettings = json_decode($disciplineSettings, true) ?? [];
                            }
                            
                            if (isset($disciplineSettings[$courseType->discipline_id]['price'])) {
                                $validated['price'] = $disciplineSettings[$courseType->discipline_id]['price'];
                                Log::info("💰 Prix automatique depuis discipline_settings du club", [
                                    'club_id' => $club->id,
                                    'discipline_id' => $courseType->discipline_id,
                                    'price' => $validated['price']
                                ]);
                            }
                        }
                    }
                }
            }

            // 🔧 CORRECTION : Fournir une location_id par défaut si elle n'est pas fournie
            if (!isset($validated['location_id']) || empty($validated['location_id'])) {
                // Chercher une location par défaut (première disponible)
                $defaultLocation = \App\Models\Location::first();
                if ($defaultLocation) {
                    $validated['location_id'] = $defaultLocation->id;
                } else {
                    // Si aucune location n'existe, créer une location par défaut
                    $defaultLocation = \App\Models\Location::create([
                        'name' => 'Location par défaut',
                        'address' => 'Non spécifiée',
                        'city' => 'Non spécifiée',
                        'postal_code' => '00000',
                        'country' => 'Belgium',
                    ]);
                    $validated['location_id'] = $defaultLocation->id;
                }
            }

            // 🔒 Règle : déduction abonnement ou récurrence → exiger un abonnement actif (sinon bloquer la création)
            $deductFromSubscription = filter_var($request->input('deduct_from_subscription', true), FILTER_VALIDATE_BOOLEAN);
            // Forcer la déduction malgré un abonnement plein : décision du club uniquement.
            $forceSubscriptionOverride = in_array($user->role, ['club', 'admin'], true)
                && filter_var($request->input('force_subscription_override', false), FILTER_VALIDATE_BOOLEAN);
            // recurring_interval : 0 = une seule séance (déduction possible sans créneau récurrent ni validation 26 sem.)
            // Si le champ est absent du JSON → rétrocompat : hebdo (1) quand déduction + élève (ancien comportement).
            if ($request->has('recurring_interval')) {
                $recurringInterval = max(0, min(52, (int) $request->input('recurring_interval')));
            } else {
                $recurringInterval = ($deductFromSubscription && !empty($validated['student_id'])) ? 1 : 0;
            }
            $recurringIntervalForRecurrence = max(0, min(52, $recurringInterval));

            $lessonAsOf = ! empty($validated['start_time'])
                ? \Carbon\Carbon::parse($validated['start_time'])
                : null;

            if (!empty($validated['student_id']) && ($deductFromSubscription || $recurringIntervalForRecurrence >= 1)) {
                $clubId = $validated['club_id'] ?? null;
                $activeSubscription = SubscriptionInstance::findActiveSubscriptionForLesson(
                    (int) $validated['student_id'],
                    (int) $validated['course_type_id'],
                    $clubId,
                    $lessonAsOf,
                    $forceSubscriptionOverride
                );
                if (!$activeSubscription && !$forceSubscriptionOverride) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Aucun abonnement actif pour cet élève et ce type de cours. La création du cours est impossible.',
                        'errors' => [
                            'student_id' => ['Aucun abonnement actif trouvé pour cet élève et ce type de cours. Veuillez souscrire un abonnement ou créer le cours sans récurrence ni déduction.'],
                        ],
                    ], 422);
                }
            }

            // 🔒 Récurrence : valider les 26 semaines avant de créer le premier cours (selon l'intervalle effectif)
            if (!empty($validated['student_id']) && $recurringIntervalForRecurrence >= 1 && !empty($validated['teacher_id']) && !empty($validated['start_time'])) {
                $startCarbon = \Carbon\Carbon::parse($validated['start_time']);
                $dayOfWeek = $startCarbon->dayOfWeek;
                $startTimeStr = $startCarbon->format('H:i:s');
                $endCarbon = isset($validated['end_time']) ? \Carbon\Carbon::parse($validated['end_time']) : $startCarbon->copy()->addMinutes($validated['duration'] ?? 60);
                $endTimeStr = $endCarbon->format('H:i:s');
                $startDateStr = $startCarbon->format('Y-m-d');

                $recurringValidator = new \App\Services\RecurringSlotValidator();
                $recurringValidation = $recurringValidator->validateRecurringAvailabilityWithoutOpenSlot(
                    (int) $validated['teacher_id'],
                    (int) $validated['student_id'],
                    $startDateStr,
                    $dayOfWeek,
                    $startTimeStr,
                    $endTimeStr,
                    $recurringIntervalForRecurrence,
                    null,
                    isset($validated['club_id']) ? (int) $validated['club_id'] : null
                );

                if (!$recurringValidation['valid']) {
                    $duplicateRecurringIds = array_values(array_unique(array_filter(array_map(
                        static fn (array $c) => ($c['type'] ?? '') === 'recurring_duplicate'
                            ? (int) ($c['recurring_slot_id'] ?? 0)
                            : 0,
                        $recurringValidation['conflicts']
                    ))));

                    Log::warning('[LessonController] POST /lessons — validation récurrence refusée (voir logs [RecurringAvailability])', [
                        'teacher_id' => (int) $validated['teacher_id'],
                        'student_id' => (int) $validated['student_id'],
                        'start_time_input' => $validated['start_time'] ?? null,
                        'parsed' => [
                            'start_date' => $startDateStr,
                            'day_of_week' => $dayOfWeek,
                            'start_time' => $startTimeStr,
                            'end_time' => $endTimeStr,
                            'recurring_interval' => $recurringIntervalForRecurrence,
                        ],
                        'conflicts_count' => count($recurringValidation['conflicts']),
                        'duplicate_recurring_slot_ids' => $duplicateRecurringIds,
                        'hint' => 'Mettre RECURRING_VALIDATION_LOG_CONFLICTS=true (.env) pour journaliser chaque conflit ([RecurringAvailability] dans les logs).',
                    ]);

                    $planningAdvice = null;
                    if (config('bookyourcoach.recurring_planning_advice.attach_on_validation_failure', true)
                        && isset($validated['club_id'])) {
                        try {
                            $planningAdvice = app(\App\Services\RecurringPlanningAdviceService::class)->buildAdvice(
                                (int) $validated['club_id'],
                                (int) $validated['teacher_id'],
                                (int) $validated['student_id'],
                                $startCarbon,
                                $endCarbon,
                                $recurringIntervalForRecurrence,
                                null,
                                isset($validated['course_type_id']) ? (int) $validated['course_type_id'] : null,
                            );
                        } catch (\Throwable $e) {
                            Log::warning('[LessonController] recurring planning advice failed', [
                                'message' => $e->getMessage(),
                            ]);
                        }
                    }

                    $errorPayload = [
                        'success' => false,
                        'message' => $recurringValidation['message'],
                        'hint' => $recurringValidation['hint'] ?? null,
                        'duplicate_recurring_slot_ids' => $duplicateRecurringIds !== [] ? $duplicateRecurringIds : null,
                        'errors' => [
                            'recurring' => array_map(function (array $c) {
                                return ($c['date'] ?? '') . ' : ' . ($c['message'] ?? '');
                            }, $recurringValidation['conflicts']),
                        ],
                        'conflicts' => $recurringValidation['conflicts'],
                    ];
                    if ($planningAdvice !== null) {
                        $errorPayload['planning_advice'] = $planningAdvice;
                    }

                    return response()->json(array_filter($errorPayload, fn ($v) => $v !== null), 422);
                }
            }

            $lesson = Lesson::create($validated);

            // Récurrence : création sync du créneau + génération des cours (validation déjà faite ci-dessus).
            if (! empty($validated['student_id']) && $recurringIntervalForRecurrence >= 1) {
                Log::info('[LessonController] Création récurrence synchrone', [
                    'lesson_id' => $lesson->id,
                    'recurring_interval' => $recurringIntervalForRecurrence,
                ]);
                $recurrenceService = new \App\Services\RecurrenceCreationService;
                $recurrenceService->createRecurrenceAndGenerateLessons(
                    $lesson,
                    $recurringIntervalForRecurrence,
                    skipValidation: true,
                    generateFutureLessons: true
                );
            }

            // Job async : déduction abonnement, notifications, rappel (récurrence + cours futurs déjà créés en sync).
            // Détection des bénéficiaires via student_id OU participants pivot (cours collectif).
            $shouldDispatchJob = $lesson->hasParticipants() && ($deductFromSubscription || $recurringIntervalForRecurrence >= 1);
            Log::info("⚡ [LessonController] Dispatch job?", [
                'lesson_id' => $lesson->id,
                'student_id' => $validated['student_id'] ?? null,
                'deduct_from_subscription' => $deductFromSubscription,
                'recurring_interval' => $recurringInterval,
                'should_dispatch' => $shouldDispatchJob,
            ]);
            if ($shouldDispatchJob) {
                ProcessLessonPostCreationJob::dispatch(
                    $lesson,
                    $recurringIntervalForRecurrence,
                    $deductFromSubscription,
                    $forceSubscriptionOverride
                );
                Log::info("⚡ [LessonController] Job dispatché pour le cours {$lesson->id}", [
                    'deduct_from_subscription' => $deductFromSubscription,
                    'force_subscription_override' => $forceSubscriptionOverride,
                    'recurring_interval' => $recurringInterval,
                ]);
            } else {
                Log::info("⚡ [LessonController] Cours {$lesson->id} créé sans job (pas d'élève ou pas de déduction ni récurrence)");
            }

            // Charger les relations nécessaires pour la réponse
            $lesson->load([
                'teacher.user:id,name,first_name,last_name,email,phone',
                'student.user:id,name,first_name,last_name,email,phone',
                'student.subscriptionInstances' => function ($query) {
                    $query->where('status', 'active')
                          ->where('expires_at', '>=', now())
                          ->whereHas('subscription')
                          ->with(['subscription.template']);
                },
                'students:id,user_id,first_name,last_name,phone',
                'students.user:id,name,email,phone',
                'courseType',
                'location',
                'club'
            ]);

            if (! $shouldDispatchJob) {
                $this->sendBookingNotifications($lesson);
            }

            $this->lessonActionLogService->log(
                $lesson,
                LessonActionLog::ACTION_CREATED,
                $user,
                $user->role,
            );

            $this->lessonMovementHistoryService->record(
                $lesson,
                LessonMovementHistory::EVENT_CREATED,
                $user,
                $user->role,
                null,
                $lesson->teacher_id !== null ? (int) $lesson->teacher_id : null,
                null,
                $lesson->start_time,
                null,
                $lesson->end_time,
                null,
                $lesson->status,
            );

            Log::info('[perf] LessonController::store', [
                'lesson_id' => $lesson->id,
                'recurring_interval' => $recurringIntervalForRecurrence,
                'ms' => (int) round((microtime(true) - $t0) * 1000),
            ]);

            return response()->json([
                'success' => true,
                'data' => $lesson,
                'message' => 'Cours créé avec succès'
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error in Lesson store:', [
                'errors' => $e->errors(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            // Vérifier si c'est une erreur de conflit horaire pour l'élève
            if (str_contains($e->getMessage(), 'déjà un cours programmé')) {
                Log::warning('Conflit horaire pour l\'élève:', [
                    'message' => $e->getMessage(),
                    'request' => $request->all()
                ]);
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage()
                ], 422);
            }
            // Créneau complet / capacité / double-booking enseignant (même plage horaire)
            if (str_contains($e->getMessage(), 'complet')
                || str_contains($e->getMessage(), 'capacité')
                || str_contains($e->getMessage(), 'ne peut pas encadrer deux cours en parallèle')
                || str_contains($e->getMessage(), 'déjà un cours qui chevauche ce créneau')
                || str_contains($e->getMessage(), 'réservation récurrente')) {
                Log::warning('Créneau ou disponibilité enseignant:', [
                    'message' => $e->getMessage(),
                    'request' => $request->all()
                ]);
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => [
                        'start_time' => [$e->getMessage()]
                    ]
                ], 422);
            }
            
            Log::error('Exception in Lesson store:', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création du cours',
                'error' => $e->getMessage(),
                'debug' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/lessons/{id}",
     *     summary="Détails d'un cours",
     *     description="Récupère les détails d'un cours spécifique",
     *     operationId="getLesson",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="ID du cours",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Détails du cours récupérés avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="data", ref="#/components/schemas/Lesson")
     *         )
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Cours non trouvé"
     *     )
     * )
     */
    public function show(string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $query = Lesson::with([
                'teacher.user:id,name,first_name,last_name,email,phone',
                'student.user:id,name,first_name,last_name,email,phone',
                'student.subscriptionInstances' => function ($query) {
                    $query->where('status', 'active')
                          ->where('expires_at', '>=', now())
                          ->whereHas('subscription')
                          ->with(['subscription.template']);
                },
                'students:id,user_id,first_name,last_name,phone',
                'students.user:id,name,email,phone',
                'courseType',
                'location',
                'club',
                // ⚠️ IMPORTANT : Charger les subscription_instances directement liées au cours
                // (utilisées pour la suppression des cours futurs)
                'subscriptionInstances' => function ($query) {
                    $query->whereHas('subscription')
                          ->with(['subscription.template']);
                }
            ]);

            $this->applyLessonAccessScope($query, $user);

            $lesson = $query->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $lesson
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du cours',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Put(
     *     path="/api/lessons/{id}",
     *     summary="Mettre à jour un cours",
     *     description="Met à jour les informations d'un cours",
     *     operationId="updateLesson",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="ID du cours",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="scheduled_at", type="string", format="datetime", example="2025-08-15 15:00:00"),
     *             @OA\Property(property="duration", type="integer", example=90),
     *             @OA\Property(property="price", type="number", format="float", example=60.00),
     *             @OA\Property(property="status", type="string", enum={"pending", "confirmed", "completed", "cancelled"}),
     *             @OA\Property(property="notes", type="string", example="Cours reporté à la demande de l'élève")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Cours mis à jour avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="data", ref="#/components/schemas/Lesson"),
     *             @OA\Property(property="message", type="string", example="Cours mis à jour avec succès")
     *         )
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Cours non trouvé"
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Erreur de validation"
     *     )
     * )
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $query = Lesson::query();

            $this->applyLessonAccessScope($query, $user);

            if ($user->role === 'student') {
                // Les étudiants ne peuvent modifier que certains champs
                $allowedFields = ['notes'];
                $request = new Request($request->only($allowedFields));
            }

            $lesson = $query->findOrFail($id);

            $validationRules = [
                'teacher_id' => 'sometimes|exists:teachers,id',
                'start_time' => 'sometimes|date',
                'end_time' => 'sometimes|date|after:start_time',
                'duration' => 'sometimes|integer|min:15|max:180',
                'price' => 'sometimes|numeric|min:0',
                'status' => 'sometimes|in:pending,confirmed,completed,cancelled',
                'notes' => 'nullable|string|max:1000',
                'est_legacy' => 'nullable|boolean',
                'deduct_from_subscription' => 'nullable|boolean',
                // Forçage club : déduire même sans place restante (dépassement assumé)
                'force_deduction' => 'sometimes|boolean',
                'update_scope' => 'sometimes|in:single,all_future',
                'force_teacher_on_exceptions' => 'sometimes|boolean',
                'recurring_interval' => 'sometimes|integer|min:1|max:52', // Support pour modification de l'intervalle
            ];

            $validated = $request->validate($validationRules);
            // Colonnes non nullables : « null » signifie « laisser le serveur décider », jamais l'écrire
            // (est_legacy suit alors l'abonnement rattaché ; cf. SubscriptionInstance::consumeLesson).
            foreach (['est_legacy', 'deduct_from_subscription'] as $nonNullable) {
                if (array_key_exists($nonNullable, $validated) && $validated[$nonNullable] === null) {
                    unset($validated[$nonNullable]);
                }
            }
            $requestedDeduction = array_key_exists('deduct_from_subscription', $validated)
                ? (bool) $validated['deduct_from_subscription']
                : null;
            // Pas une colonne : ne jamais le transmettre à $lesson->update(). Forçage réservé au club.
            $forceDeduction = (bool) ($validated['force_deduction'] ?? false) && $user->role === 'club';
            unset($validated['force_deduction']);
            $updateScope = $validated['update_scope'] ?? 'single';
            $forceTeacherOnExceptions = (bool) ($validated['force_teacher_on_exceptions'] ?? false);

            // Vérifier la disponibilité si la date/heure ou l'enseignant change
            if (isset($validated['start_time']) || isset($validated['teacher_id'])) {
                $newStartTime = $validated['start_time'] ?? $lesson->start_time;
                $newTeacherId = $validated['teacher_id'] ?? $lesson->teacher_id;
                // Calculer la durée : utiliser la durée fournie, ou celle du type de cours, ou 60 par défaut
                $newDuration = $validated['duration'] ?? null;
                if (!$newDuration && $lesson->courseType) {
                    $newDuration = $lesson->courseType->duration_minutes ?? $lesson->courseType->duration ?? 60;
                }
                $newDuration = $newDuration ?? 60;
                
                // Récupérer le club
                $clubId = $lesson->club_id;
                if (!$clubId) {
                    $user = Auth::user();
                    if ($user->role === 'club') {
                        $club = $user->getFirstClub();
                        $clubId = $club ? $club->id : null;
                    }
                }
                
                if ($clubId) {
                    // Compter les élèves du cours (pour vérifier la capacité)
                    $studentCount = 0;
                    if ($lesson->student_id) {
                        $studentCount++;
                    }
                    $studentCount += $lesson->students()->count();
                    
                    // Vérifier la disponibilité du créneau et de l'enseignant
                    // Exclure le cours actuel de la vérification
                    try {
                        $this->checkSlotCapacityForUpdate($newStartTime, $clubId, $newTeacherId, $studentCount, $lesson->id, $newDuration);
                    } catch (\Exception $e) {
                        return response()->json([
                            'success' => false,
                            'message' => $e->getMessage()
                        ], 422);
                    }
                }
            }

            // Si le statut passe à 'completed', déduire automatiquement le cours de l'abonnement
            $oldStatus = $lesson->status;
            $newStatus = $validated['status'] ?? $oldStatus;

            if ($oldStatus !== 'cancelled' && $newStatus === 'cancelled') {
                $cancelRole = match ($user->role) {
                    'teacher' => 'teacher',
                    'club' => 'club',
                    default => 'club',
                };
                LessonCancellationAudit::applyToLesson($lesson, $user, $cancelRole, true);
                if ($user->role === 'club') {
                    $validated['cancellation_count_in_subscription'] = false;
                }
            }
            
            if ($oldStatus !== 'completed' && $newStatus === 'completed' && $lesson->hasParticipants()) {
                $this->consumeLessonFromSubscription($lesson);
            }

            // Stocker l'ancienne valeur de start_time avant la mise à jour
            $oldStartTime = $lesson->start_time ? Carbon::parse($lesson->start_time) : null;
            $oldTeacherId = $lesson->teacher_id;
            $oldEndTime = $lesson->end_time
                ? Carbon::parse($lesson->end_time)
                : ($oldStartTime ? $oldStartTime->copy()->addMinutes(60) : null);

            // Si start_time ou duration change, recalculer end_time
            if (isset($validated['start_time']) || isset($validated['duration'])) {
                $newStartTime = Carbon::parse($validated['start_time'] ?? $lesson->start_time);
                $duration = $validated['duration'] ?? null;
                if (!$duration && $lesson->courseType) {
                    $duration = $lesson->courseType->duration_minutes ?? $lesson->courseType->duration ?? 60;
                }
                $duration = $duration ?? 60;
                $validated['end_time'] = $newStartTime->copy()->addMinutes($duration)->format('Y-m-d H:i:s');
            }

            // Pré-validation du déplacement / changement d'intervalle (26 semaines)
            if (
                $updateScope === 'all_future'
                && $oldStartTime
                && $oldEndTime
                && isset($validated['start_time'])
            ) {
                $lesson->loadMissing('subscriptionInstances');
                if ($lesson->subscriptionInstances->isNotEmpty()) {
                    $targetStudentId = $this->lessonDeletionService->resolveParticipantStudentId($lesson);
                    if ($targetStudentId !== null) {
                        $newStartForValidation = Carbon::parse($validated['start_time']);
                        $newEndForValidation = Carbon::parse($validated['end_time'] ?? $validated['start_time']);
                        $excludeFutureIds = $this->lessonDeletionService->queryFutureLessonsForSameSlot(
                            $lesson,
                            $lesson->subscriptionInstances->first(),
                            $targetStudentId,
                            'update',
                            $oldStartTime,
                            $oldEndTime,
                            $oldStartTime,
                        )->pluck('id')->map(fn ($id) => (int) $id)->all();
                        $relocationConflicts = $this->recurringSlotRelocationService->validateRelocation(
                            $lesson,
                            $lesson->subscriptionInstances->first(),
                            $targetStudentId,
                            (int) $oldTeacherId,
                            $oldStartTime,
                            $oldEndTime,
                            $newStartForValidation,
                            $newEndForValidation,
                            isset($validated['teacher_id']) ? (int) $validated['teacher_id'] : null,
                            isset($validated['recurring_interval']) ? (int) $validated['recurring_interval'] : null,
                            $excludeFutureIds,
                        );
                        if ($relocationConflicts !== []) {
                            // Mêmes alternatives qu'à la création : l'utilisateur doit pouvoir
                            // rebondir sur un créneau libre, pas seulement constater le refus.
                            $relocatedSlotIds = $this->recurringSlotRelocationService
                                ->findActiveSlotsForSchedule(
                                    $lesson->subscriptionInstances->first(),
                                    $targetStudentId,
                                    (int) $oldTeacherId,
                                    $oldStartTime,
                                    $oldEndTime,
                                )
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id)
                                ->all();

                            return response()->json($this->buildConflictResponse(
                                'Impossible de déplacer la réservation récurrente : conflits sur les 26 prochaines semaines.',
                                $relocationConflicts,
                                clubId: $lesson->club_id ? (int) $lesson->club_id : null,
                                teacherId: isset($validated['teacher_id']) ? (int) $validated['teacher_id'] : (int) $lesson->teacher_id,
                                studentId: $targetStudentId,
                                start: $newStartForValidation,
                                end: $newEndForValidation,
                                recurringInterval: isset($validated['recurring_interval'])
                                    ? max(1, (int) $validated['recurring_interval'])
                                    : 1,
                                // Ne pas se heurter aux cours ni à la série qu'on est justement en
                                // train de déplacer : sinon toutes les alternatives sont invalidées.
                                excludeLessonIds: array_values(array_unique([...$excludeFutureIds, (int) $lesson->id])),
                                excludeRecurringSlotIds: $relocatedSlotIds,
                                courseTypeId: isset($validated['course_type_id']) ? (int) $validated['course_type_id'] : null,
                            ), 422);
                        }
                    }
                }
            }

            $updatedFutureLessonsCount = 0;
            $skippedFutureLessons = [];
            $beforeSnapshot = $this->lessonMovementHistoryService->snapshot($lesson);

            DB::transaction(function () use (
                &$lesson,
                &$updatedFutureLessonsCount,
                &$skippedFutureLessons,
                $validated,
                $updateScope,
                $oldStartTime,
                $oldEndTime,
                $oldTeacherId,
                $forceTeacherOnExceptions,
                $user,
                $beforeSnapshot,
            ) {
            $lesson->update($validated);
            
            Log::info("🔍 Vérification mise à jour cours futurs", [
                'update_scope' => $updateScope,
                'old_start_time' => $oldStartTime ? $oldStartTime->toDateTimeString() : null,
                'has_start_time_in_validated' => isset($validated['start_time']),
                'start_time_in_validated' => $validated['start_time'] ?? null
            ]);
            
            if ($updateScope === 'all_future' && $oldStartTime && $oldEndTime && isset($validated['start_time'])) {
                $lesson->load('subscriptionInstances');
                
                Log::info("✅ Conditions remplies pour mise à jour cours futurs", [
                    'subscription_instances_count' => $lesson->subscriptionInstances()->count(),
                    'has_recurring_interval' => isset($validated['recurring_interval'])
                ]);
                
                if ($lesson->subscriptionInstances()->count() > 0) {
                    $subscriptionInstance = $lesson->subscriptionInstances()->first();
                    
                    $targetStudentId = $this->lessonDeletionService->resolveParticipantStudentId($lesson);

                    $futureLessons = $targetStudentId !== null
                        ? $this->lessonDeletionService->queryFutureLessonsForSameSlot(
                            $lesson,
                            $subscriptionInstance,
                            $targetStudentId,
                            'update',
                            $oldStartTime,
                            $oldEndTime,
                            $oldStartTime,
                        )
                        : collect();

                    $requestedInterval = isset($validated['recurring_interval'])
                        ? (int) $validated['recurring_interval']
                        : null;
                    $intervalActuallyChanged = false;
                    $activeSlotsForInterval = collect();
                    if ($requestedInterval !== null && $targetStudentId !== null) {
                        $activeSlotsForInterval = $this->recurringSlotRelocationService->findActiveSlotsForSchedule(
                            $subscriptionInstance,
                            $targetStudentId,
                            (int) $oldTeacherId,
                            $oldStartTime,
                            $oldEndTime,
                        );
                        if ($activeSlotsForInterval->isEmpty()) {
                            throw new \RuntimeException(
                                'Aucune série récurrente active trouvée pour ce créneau. Impossible de changer l\'intervalle.'
                            );
                        }
                        $currentInterval = max(1, min(52, (int) ($activeSlotsForInterval->first()->recurring_interval ?? 1)));
                        $intervalActuallyChanged = $currentInterval !== $requestedInterval;
                    }

                    if ($intervalActuallyChanged) {
                        if ($targetStudentId === null) {
                            throw new \RuntimeException(
                                'Impossible de changer l\'intervalle de récurrence : élève cible non déterminé.'
                            );
                        }

                        $newStartTime = Carbon::parse($lesson->start_time);
                        $newEndTime = Carbon::parse($lesson->end_time ?? $lesson->start_time);
                        $scheduleChanged = $this->recurringSlotRelocationService->hasSlotScheduleChanged(
                            $oldStartTime,
                            $newStartTime,
                            $oldEndTime,
                            $newEndTime,
                        );

                        // Ne libérer l'ancienne série que si le jour/horaire change aussi
                        if ($scheduleChanged) {
                            $this->recurringSlotRelocationService->releaseActiveSlotsForSchedule(
                                $subscriptionInstance,
                                $targetStudentId,
                                (int) $oldTeacherId,
                                $oldStartTime,
                                $oldEndTime,
                                'Libération automatique : changement d\'intervalle et d\'horaire (cours #' . $lesson->id . ')',
                            );
                        }

                        Log::info("🔄 Changement d'intervalle de récurrence détecté", [
                            'new_recurring_interval' => $requestedInterval,
                            'schedule_changed' => $scheduleChanged,
                            'future_lessons_to_delete' => $futureLessons->count(),
                        ]);

                        $deletedCount = 0;
                        foreach ($futureLessons as $futureLesson) {
                            $futureLesson->delete();
                            $deletedCount++;
                        }

                        $dayOfWeek = $newStartTime->dayOfWeek;
                        $timeStart = $newStartTime->format('H:i:s');

                        $durationMinutes = $validated['duration'] ?? null;
                        if (! $durationMinutes && $lesson->courseType) {
                            $durationMinutes = $lesson->courseType->duration_minutes ?? $lesson->courseType->duration ?? 60;
                        }
                        $durationMinutes = $durationMinutes ?? 60;
                        $timeEnd = $newStartTime->copy()->addMinutes($durationMinutes)->format('H:i:s');
                        $teacherIdForSlot = (int) ($lesson->teacher_id ?? $oldTeacherId);

                        $recurringSlot = null;
                        if (! $scheduleChanged) {
                            $recurringSlot = $activeSlotsForInterval->first();
                        } else {
                            $recurringSlot = SubscriptionRecurringSlot::where('subscription_instance_id', $subscriptionInstance->id)
                                ->where('student_id', $targetStudentId)
                                ->where('teacher_id', $teacherIdForSlot)
                                ->where('day_of_week', $dayOfWeek)
                                ->where('start_time', $timeStart)
                                ->where('status', 'active')
                                ->first();
                        }

                        if ($recurringSlot) {
                            $recurringSlot->update([
                                'recurring_interval' => $requestedInterval,
                                'teacher_id' => $teacherIdForSlot,
                                'day_of_week' => $dayOfWeek,
                                'start_time' => $timeStart,
                                'end_time' => $timeEnd,
                            ]);
                        } else {
                            $recurringStartDate = $newStartTime->copy()->startOfDay();
                            $subscriptionExpiresAt = $subscriptionInstance->recurrenceEndBoundary();
                            $recurringEndDate = SubscriptionRecurringSlot::resolveEndDate(
                                $recurringStartDate,
                                $subscriptionExpiresAt
                            );

                            $recurringSlot = SubscriptionRecurringSlot::create([
                                'subscription_instance_id' => $subscriptionInstance->id,
                                'teacher_id' => $teacherIdForSlot,
                                'student_id' => $targetStudentId,
                                'day_of_week' => $dayOfWeek,
                                'start_time' => $timeStart,
                                'end_time' => $timeEnd,
                                'recurring_interval' => $requestedInterval,
                                'start_date' => $recurringStartDate,
                                'end_date' => $recurringEndDate,
                                'status' => 'active',
                            ]);
                        }

                        $legacyService = new \App\Services\LegacyRecurringSlotService();
                        $startDate = $newStartTime->copy()->addWeeks($requestedInterval);
                        $stats = $legacyService->generateLessonsForSlot($recurringSlot, $startDate, null);

                        if ($deletedCount > 0 && ($stats['generated'] ?? 0) === 0) {
                            throw new \RuntimeException(
                                'Échec de la régénération des cours futurs après changement d\'intervalle. Aucune modification n\'a été conservée.'
                            );
                        }

                        $updatedFutureLessonsCount = $stats['generated'];
                    } else {
                        // Logique existante : mettre à jour les cours futurs un par un
                        $newStartTime = Carbon::parse($lesson->start_time);
                        
                        // Extraire l'heure et les minutes de la nouvelle date/heure
                        // On va appliquer cette nouvelle heure à tous les cours futurs en gardant leurs dates respectives
                        $newHour = $newStartTime->hour;
                        $newMinute = $newStartTime->minute;
                        $newSecond = $newStartTime->second;
                        
                        // Calculer le décalage de jours (pour déplacer les dates si nécessaire)
                        $oldDate = $oldStartTime->copy()->startOfDay();
                        $newDate = $newStartTime->copy()->startOfDay();
                        $dateOffset = intval(($newDate->timestamp - $oldDate->timestamp) / 86400); // 86400 secondes par jour
                        
                        Log::info("🔄 Mise à jour des cours futurs", [
                            'lesson_id' => $lesson->id,
                            'old_start_time' => $oldStartTime->toDateTimeString(),
                            'new_start_time' => $newStartTime->toDateTimeString(),
                            'new_hour' => $newHour,
                            'new_minute' => $newMinute,
                            'date_offset_days' => $dateOffset,
                            'future_lessons_count' => $futureLessons->count(),
                            'subscription_instance_id' => $subscriptionInstance->id
                        ]);
                    
                        // Mettre à jour chaque cours futur (fail-fast : rollback transaction si un échec)
                        foreach ($futureLessons as $futureLesson) {
                        try {
                        $futureBefore = $this->lessonMovementHistoryService->snapshot($futureLesson);
                        $futureStartTime = Carbon::parse($futureLesson->start_time);

                        $newFutureStartTime = $futureStartTime->copy();
                        if ($dateOffset > 0) {
                            $newFutureStartTime->addDays($dateOffset);
                        } elseif ($dateOffset < 0) {
                            $newFutureStartTime->subDays(abs($dateOffset));
                        }

                        $newFutureStartTime->setTime($newHour, $newMinute, $newSecond);

                        $clubId = $futureLesson->club_id;
                        $requestedTeacherId = isset($validated['teacher_id']) ? (int) $validated['teacher_id'] : null;
                        $teacherChanging = $requestedTeacherId !== null
                            && $requestedTeacherId !== (int) $oldTeacherId;
                        $isTeacherException = $teacherChanging
                            && (int) $futureLesson->teacher_id !== (int) $oldTeacherId
                            && ! $forceTeacherOnExceptions;

                        if ($isTeacherException) {
                            $skippedFutureLessons[] = [
                                'id' => (int) $futureLesson->id,
                                'start_time' => optional($futureLesson->start_time)?->toIso8601String()
                                    ?? (string) $futureLesson->start_time,
                                'teacher_id' => (int) $futureLesson->teacher_id,
                                'reason' => 'teacher_exception',
                            ];
                            // Propager l'horaire sans écraser le moniteur d'exception
                            $teacherId = (int) $futureLesson->teacher_id;
                        } else {
                            $teacherId = $requestedTeacherId ?? (int) $futureLesson->teacher_id;
                        }

                        $studentCount = 0;
                        if ($futureLesson->student_id) {
                            $studentCount++;
                        }
                        $studentCount += $futureLesson->students()->count();

                        $duration = $validated['duration'] ?? null;
                        if (!$duration && $futureLesson->courseType) {
                            $duration = $futureLesson->courseType->duration_minutes ?? $futureLesson->courseType->duration ?? 60;
                        }
                        $duration = $duration ?? 60;

                        $this->checkSlotCapacityForUpdate(
                            $newFutureStartTime->toDateTimeString(),
                            $clubId,
                            $teacherId,
                            $studentCount,
                            $futureLesson->id,
                            $duration
                        );

                        $newFutureEndTime = $newFutureStartTime->copy()->addMinutes($duration);

                        $futureLesson->update([
                            'start_time' => $newFutureStartTime->toDateTimeString(),
                            'end_time' => $newFutureEndTime->toDateTimeString(),
                            'teacher_id' => $teacherId
                        ]);

                        if (! $isTeacherException) {
                            $updatedFutureLessonsCount++;
                        }

                        $this->lessonMovementHistoryService->recordChange(
                            $futureLesson->fresh(),
                            $futureBefore,
                            $isTeacherException
                                ? LessonMovementHistory::EVENT_TEACHER_EXCEPTION_SKIPPED
                                : LessonMovementHistory::EVENT_UPDATED,
                            $user,
                            $user->role,
                            $updateScope,
                            (int) $lesson->id,
                            $isTeacherException
                                ? ['reason' => 'teacher_exception', 'requested_teacher_id' => $requestedTeacherId]
                                : [],
                        );
                        } catch (\Exception $e) {
                            Log::warning("❌ Impossible de mettre à jour le cours futur {$futureLesson->id}", [
                                'error' => $e->getMessage(),
                            ]);
                            throw new \RuntimeException(
                                'Impossible de mettre à jour tous les cours futurs : '.$e->getMessage()
                            );
                        }
                }
                        if ($targetStudentId !== null) {
                            $newStartTime = Carbon::parse($lesson->start_time);
                            $newEndTime = Carbon::parse($lesson->end_time ?? $lesson->start_time);
                            $newTeacherId = isset($validated['teacher_id']) ? (int) $validated['teacher_id'] : null;
                            $relocated = $this->recurringSlotRelocationService->relocateForAllFutureUpdate(
                                $lesson,
                                $subscriptionInstance,
                                $targetStudentId,
                                (int) $oldTeacherId,
                                $oldStartTime,
                                $oldEndTime,
                                $newStartTime,
                                $newEndTime,
                                $newTeacherId,
                            );
                            // Horaire inchangé : synchroniser le moniteur sur la série active
                            if (
                                $relocated === null
                                && $newTeacherId !== null
                                && $newTeacherId !== (int) $oldTeacherId
                            ) {
                                $this->recurringSlotRelocationService->syncTeacherForSchedule(
                                    $subscriptionInstance,
                                    $targetStudentId,
                                    (int) $oldTeacherId,
                                    $newTeacherId,
                                    $newStartTime,
                                    $newEndTime,
                                );
                            }
                        }
                    } // Fin du else (logique de mise à jour individuelle)
                }
            }
            }); // Fin transaction all_future / update cours

            // « Déduire d'un abonnement » : le cours doit réellement être rattaché (ou détaché).
            $subscriptionLink = $requestedDeduction !== null
                ? $this->syncLessonSubscriptionLink($lesson->fresh(), $requestedDeduction, $forceDeduction)
                : null;

            $message = 'Cours mis à jour avec succès';
            if ($subscriptionLink && $subscriptionLink['message']) {
                $message .= '. '.$subscriptionLink['message'];
            }
            if ($updateScope === 'all_future' && $updatedFutureLessonsCount > 0) {
                $message .= ". {$updatedFutureLessonsCount} cours futur(s) ont également été mis à jour.";
            }
            $skippedCount = count($skippedFutureLessons);
            if ($updateScope === 'all_future' && $skippedCount > 0) {
                $message .= " {$skippedCount} occurrence(s) conservée(s) (moniteur différent).";
            }

            $lesson->refresh();
            $this->lessonMovementHistoryService->recordChange(
                $lesson,
                $beforeSnapshot,
                LessonMovementHistory::EVENT_UPDATED,
                $user,
                $user->role,
                $updateScope,
                null,
                [
                    'force_teacher_on_exceptions' => $forceTeacherOnExceptions,
                    'skipped_future_lessons_count' => $skippedCount,
                ],
            );

            $this->lessonActionLogService->log(
                $lesson,
                LessonActionLog::ACTION_UPDATED,
                $user,
                $user->role,
                meta: [
                    'update_scope' => $updateScope ?? 'single',
                    'updated_future_lessons_count' => $updatedFutureLessonsCount,
                    'old_teacher_id' => $oldTeacherId !== null ? (int) $oldTeacherId : null,
                    'skipped_future_lessons_count' => $skippedCount,
                    'force_teacher_on_exceptions' => $forceTeacherOnExceptions,
                ],
            );

            return response()->json([
                'success' => true,
                'data' => $lesson->fresh([
                    'teacher.user',
                    'student.user',
                    'student.subscriptionInstances' => function ($query) {
                        $query->where('status', 'active')
                              ->where('expires_at', '>=', now())
                              ->whereHas('subscription')
                              ->with(['subscription.template']);
                    },
                    'students:id,user_id,first_name,last_name,phone',
                    'students.user:id,name,email,phone',
                    'courseType',
                    'location'
                ]),
                'message' => $message,
                'subscription_link' => $subscriptionLink,
                'updated_future_lessons_count' => $updatedFutureLessonsCount,
                'skipped_future_lessons' => $skippedFutureLessons,
                'skipped_future_lessons_count' => $skippedCount,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé'
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'déjà un cours programmé')) {
                Log::warning('Conflit horaire élève (mise à jour cours)', [
                    'lesson_id' => $id,
                    'message' => $e->getMessage(),
                    'request' => $request->all(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            if (str_contains($e->getMessage(), 'complet')
                || str_contains($e->getMessage(), 'capacité')
                || str_contains($e->getMessage(), 'ne peut pas encadrer deux cours en parallèle')
                || str_contains($e->getMessage(), 'déjà un cours qui chevauche ce créneau')
                || str_contains($e->getMessage(), 'réservation récurrente')) {
                Log::warning('Créneau ou disponibilité enseignant (mise à jour cours)', [
                    'lesson_id' => $id,
                    'message' => $e->getMessage(),
                    'request' => $request->all(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => [
                        'start_time' => [$e->getMessage()],
                    ],
                ], 422);
            }

            if (str_contains($e->getMessage(), 'régénération des cours futurs')
                || str_contains($e->getMessage(), 'intervalle de récurrence')
                || str_contains($e->getMessage(), 'série récurrente active')
                || str_contains($e->getMessage(), 'Impossible de mettre à jour tous les cours futurs')) {
                Log::warning('Échec modification récurrence (mise à jour cours)', [
                    'lesson_id' => $id,
                    'message' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            Log::error('Erreur lors de la mise à jour du cours', [
                'lesson_id' => $id,
                'user_id' => Auth::id(),
                'error_message' => $e->getMessage(),
                'error_trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du cours: ' . $e->getMessage(),
                'error' => config('app.debug') ? $e->getMessage() : 'Une erreur est survenue lors de la mise à jour'
            ], 500);
        }
    }

    /**
     * @OA\Delete(
     *     path="/api/lessons/{id}",
     *     summary="Supprimer un cours",
     *     description="Supprime un cours (ou l'annule selon le contexte)",
     *     operationId="deleteLesson",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="ID du cours",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Cours supprimé avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Cours supprimé avec succès")
     *         )
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Cours non trouvé"
     *     )
     * )
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        try {
            $user = Auth::user();

            if ($user->role === 'teacher') {
                return response()->json([
                    'success' => false,
                    'message' => 'La suppression d\'un cours depuis le planning enseignant n\'est pas autorisée. Contactez le responsable du club.',
                ], 403);
            }

            // Élève : l'annulation passe par /student/bookings/{id}/cancel (délai,
            // certificat médical, journal). La suppression directe lui est fermée.
            if ($user->role !== 'club' && ! $user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Annulez ce cours depuis votre espace élève.',
                ], 403);
            }

            // Club avec cancel_scope (modale planning) → déléguer à cancelWithFuture pour gérer single/all_future
            if ($user->role === 'club' && $request->input('cancel_scope')) {
                return $this->cancelWithFuture($request, $id);
            }

            $query = Lesson::query();

            // Vérifier les permissions selon le rôle
            $this->applyLessonAccessScope($query, $user);

            $lesson = $query->findOrFail($id);

            // Club sans cancel_scope : annulation (conservation en base pour historique / journal)
            // Suppression définitive : DELETE avec cancel_scope + action=delete (cancelWithFuture)
            if ($user->role === 'club') {
                if ($lesson->status === 'cancelled') {
                    return response()->json([
                        'success' => true,
                        'message' => 'Cours déjà annulé',
                    ]);
                }

                LessonCancellationAudit::applyToLesson($lesson, $user, 'club', true);
                $this->applyClubSubscriptionReleaseOnCancellation($lesson);
                $lesson->status = 'cancelled';
                $lesson->save();
                $this->lessonActionLogService->log(
                    $lesson,
                    LessonActionLog::ACTION_CANCELLED,
                    $user,
                    'club',
                );
                $message = 'Cours annulé avec succès';
            } elseif ($lesson->start_time > now() && $lesson->status === 'pending') {
                LessonCancellationAudit::applyToLesson($lesson, $user, 'club', true);
                $this->applyClubSubscriptionReleaseOnCancellation($lesson);
                $lesson->status = 'cancelled';
                $lesson->save();
                $this->lessonActionLogService->log(
                    $lesson,
                    LessonActionLog::ACTION_CANCELLED,
                    $user,
                    'club',
                );
                $message = 'Cours annulé avec succès';
            } else {
                $this->lessonActionLogService->log(
                    $lesson,
                    LessonActionLog::ACTION_DELETED,
                    $user,
                    'club',
                );
                $lesson->delete();
                $message = 'Cours supprimé avec succès';
            }

            return response()->json([
                'success' => true,
                'message' => $message
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression du cours',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/students/{id}/lessons",
     *     summary="Cours d'un étudiant",
     *     description="Récupère les cours d'un étudiant spécifique",
     *     operationId="getStudentLessons",
     *     tags={"Lessons"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="ID de l'étudiant",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Cours de l'étudiant récupérés avec succès",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/Lesson")
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Étudiant non trouvé"
     *     )
     * )
     */
    public function studentLessons(string $id): JsonResponse
    {
        try {
            $user = Auth::user();

            // Vérifier que l'utilisateur a le droit de voir ces cours
            if ($user->role === 'student') {
                $student = $user->student;
                if (!$student || $student->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Accès non autorisé'
                    ], 403);
                }
            }

            $lessons = Lesson::where('student_id', $id)
                ->with(['teacher.user', 'courseType', 'location'])
                ->orderBy('start_time', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $lessons
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des cours',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Envoie les notifications de réservation
     */
    private function sendBookingNotifications(Lesson $lesson): void
    {
        try {
            // Notifier l'enseignant
            if ($lesson->teacher && $lesson->teacher->user) {
                $lesson->teacher->user->notify(new LessonBookedNotification($lesson));
            }

            // Notifier l'élève si ce n'est pas lui qui a créé la réservation
            if ($lesson->student && $lesson->student->user && $lesson->student->user->id !== Auth::id()) {
                $lesson->student->user->notify(new LessonBookedNotification($lesson));
            }

            app(LessonBookingNotificationService::class)->notifyClubStakeholdersOfNewBooking($lesson);
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer la création de la leçon
            Log::error("Erreur lors de l'envoi des notifications de réservation: " . $e->getMessage());
        }
    }

    /**
     * E-mails personnalisés (élève, enseignant, responsable club) après annulation depuis le planning club.
     *
     * @param  array<int>  $lessonIds
     */
    private function sendClubPlanningCancellationNotifications(array $lessonIds, string $reason, User $cancelledBy): void
    {
        $lessonIds = array_values(array_unique(array_filter($lessonIds)));
        if ($lessonIds === []) {
            return;
        }

        try {
            $lessons = Lesson::query()
                ->whereIn('id', $lessonIds)
                ->with(['student.user', 'students.user', 'teacher.user', 'club'])
                ->get();

            if ($lessons->isEmpty()) {
                return;
            }

            $first = $lessons->first();
            $teacherUser = $first?->teacher?->user;

            $studentUsersToNotify = collect();
            foreach ($lessons as $lesson) {
                if ($lesson->student_id && $lesson->student?->user) {
                    $studentUsersToNotify->push($lesson->student->user);
                }
                foreach ($lesson->students as $lessonStudent) {
                    if ($lessonStudent->user) {
                        $studentUsersToNotify->push($lessonStudent->user);
                    }
                }
            }
            $studentUsersToNotify = $studentUsersToNotify
                ->unique('id')
                ->filter(function (User $u) {
                    return $u->email && filter_var($u->email, FILTER_VALIDATE_EMAIL);
                });

            foreach ($studentUsersToNotify as $studentUser) {
                $studentUser->notify(new LessonCancelledNotification(
                    $lessonIds,
                    $reason,
                    $cancelledBy->id,
                    LessonCancelledNotification::RECIPIENT_STUDENT
                ));
            }

            if ($teacherUser) {
                $teacherUser->notify(new LessonCancelledNotification(
                    $lessonIds,
                    $reason,
                    $cancelledBy->id,
                    LessonCancelledNotification::RECIPIENT_TEACHER
                ));
            }

            $club = $first?->club;
            if ($club) {
                $stakeholders = $club->stakeholderUsersNotifiableByMail();

                if ($stakeholders->isNotEmpty()) {
                    Notification::send(
                        $stakeholders->unique('id')->values(),
                        new LessonCancelledNotification(
                            $lessonIds,
                            $reason,
                            $cancelledBy->id,
                            LessonCancelledNotification::RECIPIENT_CLUB_MANAGER
                        )
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('Erreur envoi e-mails annulation planning club: '.$e->getMessage(), [
                'lesson_ids' => $lessonIds,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Consomme un cours de l'abonnement quand le statut passe à 'completed'
     */
    /**
     * Réponse 422 de conflit de récurrence, avec les alternatives quand elles sont calculables.
     *
     * Partagé par la création et le déplacement : la même erreur doit proposer la même issue.
     * L'appel au service d'alternatives est best-effort — il peut solliciter l'IA, et une panne
     * de ce côté ne doit pas transformer une 422 en 500.
     *
     * @param  array<int, array<string, mixed>>  $conflicts
     * @param  array<int, int>  $excludeLessonIds
     * @param  array<int, int>  $excludeRecurringSlotIds
     * @return array<string, mixed>
     */
    private function buildConflictResponse(
        string $message,
        array $conflicts,
        ?int $clubId,
        ?int $teacherId,
        ?int $studentId,
        Carbon $start,
        Carbon $end,
        int $recurringInterval,
        array $excludeLessonIds = [],
        array $excludeRecurringSlotIds = [],
        ?int $courseTypeId = null,
        ?string $hint = null,
    ): array {
        $payload = [
            'success' => false,
            'message' => $message,
            'hint' => $hint,
            'conflicts' => $conflicts,
        ];

        $attach = config('bookyourcoach.recurring_planning_advice.attach_on_validation_failure', true);

        if ($attach && $clubId !== null && $teacherId !== null && $studentId !== null) {
            try {
                $payload['planning_advice'] = app(\App\Services\RecurringPlanningAdviceService::class)->buildAdvice(
                    $clubId,
                    $teacherId,
                    $studentId,
                    $start,
                    $end,
                    max(1, $recurringInterval),
                    $excludeLessonIds !== [] ? $excludeLessonIds : null,
                    $courseTypeId,
                    $excludeRecurringSlotIds,
                );
            } catch (\Throwable $e) {
                Log::warning('[LessonController] alternatives de planning indisponibles', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return array_filter($payload, fn ($v) => $v !== null);
    }

    private function consumeLessonFromSubscription(Lesson $lesson): void
    {
        // Utiliser la même logique que tryConsumeSubscription
        $this->tryConsumeSubscription($lesson);
    }

    /**
     * Essaie de consommer un abonnement actif pour ce cours
     * RÈGLE FIFO : Consomme toujours l'abonnement le plus ancien en premier
     */
    private function tryConsumeSubscription(Lesson $lesson, bool $force = false): void
    {
        try {
            if (!$lesson->course_type_id) {
                return;
            }

            // Récupérer les IDs des étudiants pour ce cours
            // Vérifier d'abord student_id (ancien système), sinon la relation many-to-many
            $studentIds = [];
            if ($lesson->student_id) {
                $studentIds[] = $lesson->student_id;
            }
            
            // Charger aussi les étudiants via la relation many-to-many
            $lessonStudents = $lesson->students()->pluck('students.id')->toArray();
            $studentIds = array_unique(array_merge($studentIds, $lessonStudents));
            
            // Si aucun étudiant, pas d'abonnement à consommer
            if (empty($studentIds)) {
                return;
            }

            $clubId = $lesson->club_id ? (int) $lesson->club_id : null;
            $asOf = $lesson->start_time ? Carbon::parse($lesson->start_time) : null;
            $consumed = false;

            foreach ($studentIds as $studentId) {
                $subscriptionInstance = SubscriptionInstance::findActiveSubscriptionForLesson(
                    (int) $studentId,
                    (int) $lesson->course_type_id,
                    $clubId,
                    $asOf,
                    $force
                );

                if (! $subscriptionInstance) {
                    continue;
                }

                try {
                    $subscriptionInstance->consumeLesson($lesson, $force);
                    $subscriptionInstance->refresh();
                    $consumed = true;

                    Log::info("✅ Cours {$lesson->id} consommé depuis l'abonnement {$subscriptionInstance->id} (FIFO created_at)", [
                        'lesson_id' => $lesson->id,
                        'subscription_instance_id' => $subscriptionInstance->id,
                        'student_id' => $studentId,
                        'lessons_used' => $subscriptionInstance->lessons_used,
                        'remaining_attachment_slots' => $subscriptionInstance->getRemainingAttachmentSlots(),
                        'status' => $subscriptionInstance->status,
                    ]);

                    break;
                } catch (\Exception $e) {
                    Log::error("❌ Erreur lors de la consommation du cours {$lesson->id} depuis l'abonnement {$subscriptionInstance->id}: " . $e->getMessage(), [
                        'lesson_id' => $lesson->id,
                        'subscription_instance_id' => $subscriptionInstance->id,
                        'student_id' => $studentId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if (! $consumed) {
                Log::info("Aucun abonnement actif trouvé pour le cours {$lesson->id} (étudiants: " . implode(', ', $studentIds) . ", type {$lesson->course_type_id})");
            }
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer la création du cours
            Log::error("Erreur lors de la consommation de l'abonnement: " . $e->getMessage());
        }
    }

    /**
     * Fin de cours pour contrôle de chevauchement (end_time > start_time attendu).
     */
    private function computeLessonEndForOverlap(Carbon $lessonStart, Lesson $lesson): Carbon
    {
        if ($lesson->end_time) {
            return Carbon::parse($lesson->end_time);
        }
        $lesson->loadMissing('courseType');
        if ($lesson->courseType && $lesson->courseType->duration_minutes) {
            return $lessonStart->copy()->addMinutes((int) $lesson->courseType->duration_minutes);
        }

        return $lessonStart->copy()->addMinutes(60);
    }

    /**
     * Règle métier : un même enseignant ne peut pas avoir deux cours qui se chevauchent le même jour (club).
     * Doit s'appliquer même sans ClubOpenSlot (sinon contournement de la règle).
     */
    private function ensureTeacherHasNoOverlappingLesson(
        string $startTime,
        int $clubId,
        int $teacherId,
        int $durationMinutes,
        ?int $excludeLessonId = null
    ): void {
        $newLessonStart = Carbon::parse($startTime);
        $newLessonEnd = $newLessonStart->copy()->addMinutes(max(1, $durationMinutes));
        $date = $newLessonStart->format('Y-m-d');
        $dayOfWeek = $newLessonStart->dayOfWeek;
        $timeStart = $newLessonStart->format('H:i:s');
        $timeEnd = $newLessonEnd->format('H:i:s');

        $query = Lesson::query()
            ->where('club_id', $clubId)
            ->where('teacher_id', $teacherId)
            ->where('status', '!=', 'cancelled')
            ->whereDate('start_time', $date)
            ->with('courseType');

        if ($excludeLessonId !== null) {
            $query->where('id', '!=', $excludeLessonId);
        }

        foreach ($query->get() as $lesson) {
            $lessonStart = Carbon::parse($lesson->start_time);
            $lessonEnd = $this->computeLessonEndForOverlap($lessonStart, $lesson);
            if ($newLessonStart->lt($lessonEnd) && $newLessonEnd->gt($lessonStart)) {
                $existingStart = $lessonStart->format('H:i');
                throw new \Exception(
                    "Impossible : cet enseignant a déjà un cours qui chevauche ce créneau (début à {$existingStart}). ".
                    'Un enseignant ne peut pas encadrer deux cours en parallèle.'
                );
            }
        }

        // Séries récurrentes actives (même avant matérialisation des Lesson)
        $validator = new \App\Services\RecurringSlotValidator;
        $occurrence = $newLessonStart->copy()->startOfDay();
        $recurringCandidates = SubscriptionRecurringSlot::query()
            ->where('status', 'active')
            ->where('teacher_id', $teacherId)
            ->where('day_of_week', $dayOfWeek)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->lessonLikeTimeWindow()
            ->byTimeRange($timeStart, $timeEnd)
            ->whereHas('subscriptionInstance.subscription', function ($q) use ($clubId) {
                $q->where('club_id', $clubId);
            })
            ->get();

        foreach ($recurringCandidates as $slot) {
            if (! $validator->subscriptionRecurringSlotFiresOnDate($slot, $occurrence)) {
                continue;
            }
            // Occurrence sans cours confirmé (= carte blanche planning) : créneau libre pour une réservation ponctuelle.
            // $excludeLessonId : en mise à jour, le cours édité matérialise lui-même sa propre série ;
            // sans cette exclusion il se déclare en conflit avec elle.
            if (! $this->recurringSlotHasActiveMaterializedLessonOnDate($slot, $date, $excludeLessonId)) {
                continue;
            }
            $slotStart = substr((string) $slot->start_time, 0, 5);
            throw new \Exception(
                "Impossible : cet enseignant a déjà une réservation récurrente qui chevauche ce créneau (début à {$slotStart}). ".
                'Un enseignant ne peut pas encadrer deux cours en parallèle.'
            );
        }
    }

    /**
     * True si la série a déjà un cours non annulé / non soft-supprimé qui matérialise l'occurrence ce jour-là.
     *
     * @param  int|null  $excludeLessonId  Cours à ignorer (celui en cours de modification), pour qu'il ne
     *                                     soit pas compté comme matérialisant la série à laquelle il appartient.
     */
    private function recurringSlotHasActiveMaterializedLessonOnDate(
        \App\Models\SubscriptionRecurringSlot $slot,
        string $dateYmd,
        ?int $excludeLessonId = null
    ): bool {
        $slotStart = Carbon::parse($dateYmd.' '.substr((string) $slot->start_time, 0, 8));
        $slotEnd = Carbon::parse($dateYmd.' '.substr((string) $slot->end_time, 0, 8));
        if ($slotEnd->lte($slotStart)) {
            $slotEnd->addDay();
        }

        $sid = (int) $slot->student_id;
        if ($sid <= 0) {
            return false;
        }

        $lessons = Lesson::query()
            ->where('student_id', $sid)
            ->where('status', '!=', 'cancelled')
            ->whereDate('start_time', $dateYmd)
            ->when($excludeLessonId !== null, fn ($q) => $q->where('id', '!=', $excludeLessonId))
            ->with('courseType')
            ->get();

        foreach ($lessons as $lesson) {
            $lessonStart = Carbon::parse($lesson->start_time);
            $lessonEnd = $this->computeLessonEndForOverlap($lessonStart, $lesson);
            if ($lessonStart->lt($slotEnd) && $lessonEnd->gt($slotStart)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie que le créneau n'est pas complet avant de créer un cours
     * 
     * Vérifie deux choses :
     * 1. max_slots : Nombre total de cours simultanés possibles dans le créneau
     * 2. max_capacity : Nombre maximum d'élèves pour l'enseignant dans ce créneau
     */
    private function checkSlotCapacity(string $startTime, int $clubId, int $teacherId, int $newLessonStudentCount = 1, array $validated = []): void
    {
        try {
            $startDateTime = Carbon::parse($startTime);
            $dayOfWeek = $startDateTime->dayOfWeek;
            $time = $startDateTime->format('H:i');
            $date = $startDateTime->format('Y-m-d');

            $courseType = null;
            if (isset($validated['course_type_id'])) {
                $courseType = \App\Models\CourseType::find($validated['course_type_id']);
            }
            $duration = $validated['duration'] ?? ($courseType ? $courseType->duration_minutes : 60);
            $duration = max(1, (int) $duration);

            $this->ensureTeacherHasNoOverlappingLesson($startTime, $clubId, $teacherId, $duration, null);

            // Trouver le créneau ouvert correspondant (capacité / max_slots — optionnel)
            $openSlot = ClubOpenSlot::where('club_id', $clubId)
                ->where('day_of_week', $dayOfWeek)
                ->where('start_time', '<=', $time)
                ->where('end_time', '>', $time)
                ->first();

            if (! $openSlot) {
                return;
            }

            $newLessonEndTime = $startDateTime->copy()->addMinutes($duration);

            // 1. Vérifier max_slots : cours qui se chevauchent réellement avec le nouveau cours
            $existingLessons = Lesson::where('club_id', $clubId)
                ->whereDate('start_time', $date)
                ->where('status', '!=', 'cancelled')
                ->with('courseType')
                ->get();

            $overlappingLessonsCount = 0;
            foreach ($existingLessons as $lesson) {
                $lessonStart = Carbon::parse($lesson->start_time);
                $lessonEnd = $this->computeLessonEndForOverlap($lessonStart, $lesson);

                if ($startDateTime->lt($lessonEnd) && $newLessonEndTime->gt($lessonStart)) {
                    $overlappingLessonsCount++;
                }
            }

            $maxSlots = $openSlot->max_slots ?? 1;

            if ($overlappingLessonsCount >= $maxSlots) {
                throw new \Exception("Ce créneau est complet ({$overlappingLessonsCount}/{$maxSlots} plages simultanées). Impossible d'ajouter un nouveau cours.");
            }

            // 2. Vérifier max_capacity : élèves pour l'enseignant à l'heure exacte de début du cours
            $startDateTime = Carbon::parse($date.' '.$time.':00');
            $endDateTime = $startDateTime->copy()->addMinute();

            $teacherLessonsAtThisTime = Lesson::where('club_id', $clubId)
                ->where('teacher_id', $teacherId)
                ->where('start_time', '>=', $startDateTime)
                ->where('start_time', '<', $endDateTime)
                ->where('status', '!=', 'cancelled')
                ->get();
            
            // Compter le nombre total d'élèves (student_id + relation many-to-many students)
            $totalStudentsForTeacher = 0;
            foreach ($teacherLessonsAtThisTime as $lesson) {
                // Compter student_id (ancien système)
                if ($lesson->student_id) {
                    $totalStudentsForTeacher++;
                }
                // Compter les étudiants via la relation many-to-many
                $totalStudentsForTeacher += $lesson->students()->count();
            }
            
            $maxCapacity = $openSlot->max_capacity ?? 1; // Par défaut 1 si non défini
            
            // Calculer le total après ajout du nouveau cours
            $totalAfterNewLesson = $totalStudentsForTeacher + $newLessonStudentCount;
            
            // Vérifier si on dépasse la capacité avec le nouveau cours
            if ($totalAfterNewLesson > $maxCapacity) {
                throw new \Exception("L'enseignant dépasserait sa capacité maximale d'élèves ({$totalAfterNewLesson}/{$maxCapacity} élèves) dans ce créneau. Actuellement : {$totalStudentsForTeacher} élèves, nouveau cours : {$newLessonStudentCount} élève(s).");
            }
            
        } catch (\Exception $e) {
            // Si c'est notre exception de capacité ou de chevauchement, la propager
            if (str_contains($e->getMessage(), 'complet')
                || str_contains($e->getMessage(), 'capacité maximale')
                || str_contains($e->getMessage(), 'déjà un cours programmé qui se chevauche')
                || str_contains($e->getMessage(), 'plusieurs cours simultanés')
                || str_contains($e->getMessage(), 'ne peut pas encadrer deux cours en parallèle')
                || str_contains($e->getMessage(), 'réservation récurrente')) {
                throw $e;
            }
            // Sinon, logger et continuer (pour ne pas bloquer si erreur technique)
            Log::warning("Erreur lors de la vérification de capacité du créneau: " . $e->getMessage());
        }
    }

    /**
     * Vérifie que le créneau n'est pas complet avant de mettre à jour un cours
     * Similaire à checkSlotCapacity mais exclut le cours actuel de la vérification
     * 
     * @param string $startTime L'heure de début du nouveau cours
     * @param int $clubId L'ID du club
     * @param int $teacherId L'ID de l'enseignant
     * @param int $studentCount Le nombre d'élèves dans le cours
     * @param int $lessonId L'ID du cours à exclure de la vérification
     * @param int $duration La durée du cours en minutes
     * @throws \Exception Si le créneau est complet ou si l'enseignant n'est pas disponible
     */
    private function checkSlotCapacityForUpdate(string $startTime, int $clubId, int $teacherId, int $studentCount, int $lessonId, int $duration): void
    {
        try {
            $startDateTime = Carbon::parse($startTime);
            $dayOfWeek = $startDateTime->dayOfWeek;
            $time = $startDateTime->format('H:i');
            $date = $startDateTime->format('Y-m-d');
            $duration = max(1, (int) $duration);

            $this->ensureTeacherHasNoOverlappingLesson($startTime, $clubId, $teacherId, $duration, $lessonId);

            $openSlot = ClubOpenSlot::where('club_id', $clubId)
                ->where('day_of_week', $dayOfWeek)
                ->where('start_time', '<=', $time)
                ->where('end_time', '>', $time)
                ->first();

            if (! $openSlot) {
                return;
            }

            $newLessonEndTime = $startDateTime->copy()->addMinutes($duration);

            $existingLessons = Lesson::where('club_id', $clubId)
                ->where('id', '!=', $lessonId)
                ->whereDate('start_time', $date)
                ->where('status', '!=', 'cancelled')
                ->with('courseType')
                ->get();

            $overlappingLessonsCount = 0;
            foreach ($existingLessons as $lesson) {
                $lessonStart = Carbon::parse($lesson->start_time);
                $lessonEnd = $this->computeLessonEndForOverlap($lessonStart, $lesson);

                if ($startDateTime->lt($lessonEnd) && $newLessonEndTime->gt($lessonStart)) {
                    $overlappingLessonsCount++;
                }
            }

            $maxSlots = $openSlot->max_slots ?? 1;

            if ($overlappingLessonsCount >= $maxSlots) {
                throw new \Exception("Ce créneau est complet ({$overlappingLessonsCount}/{$maxSlots} plages simultanées). Impossible de modifier ce cours.");
            }

            // Vérifier max_capacity : élèves pour l'enseignant à l'heure exacte du cours
            $startDateTime = Carbon::parse($date.' '.$time.':00');
            $endDateTime = $startDateTime->copy()->addMinute();
            
            $teacherLessonsAtThisTime = Lesson::where('club_id', $clubId)
                ->where('teacher_id', $teacherId)
                ->where('id', '!=', $lessonId) // Exclure le cours actuel
                ->where('start_time', '>=', $startDateTime)
                ->where('start_time', '<', $endDateTime)
                ->where('status', '!=', 'cancelled')
                ->get();
            
            $totalStudentsForTeacher = 0;
            foreach ($teacherLessonsAtThisTime as $lesson) {
                if ($lesson->student_id) {
                    $totalStudentsForTeacher++;
                }
                $totalStudentsForTeacher += $lesson->students()->count();
            }
            
            $maxCapacity = $openSlot->max_capacity ?? 1;
            $totalAfterUpdate = $totalStudentsForTeacher + $studentCount;
            
            if ($totalAfterUpdate > $maxCapacity) {
                throw new \Exception("L'enseignant dépasserait sa capacité maximale d'élèves ({$totalAfterUpdate}/{$maxCapacity} élèves) dans ce créneau. Actuellement : {$totalStudentsForTeacher} élèves, cours modifié : {$studentCount} élève(s).");
            }
            
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'complet')
                || str_contains($e->getMessage(), 'capacité maximale')
                || str_contains($e->getMessage(), 'déjà un cours programmé qui se chevauche')
                || str_contains($e->getMessage(), 'plusieurs cours simultanés')
                || str_contains($e->getMessage(), 'ne peut pas encadrer deux cours en parallèle')
                || str_contains($e->getMessage(), 'réservation récurrente')) {
                throw $e;
            }
            Log::warning("Erreur lors de la vérification de capacité du créneau pour mise à jour: " . $e->getMessage());
        }
    }

    /**
     * Vérifie qu'un élève n'est pas déjà inscrit à la même heure
     * 
     * @param int $studentId L'ID de l'élève
     * @param string $startTime L'heure de début du cours (format Y-m-d H:i:s)
     * @throws \Exception Si l'élève a déjà un cours à cette heure
     */
    private function checkStudentTimeConflict(int $studentId, string $startTime): void
    {
        try {
            $startDateTime = Carbon::parse($startTime);
            $date = $startDateTime->format('Y-m-d');
            $time = $startDateTime->format('H:i');
            
            // Créer une plage de temps très précise (même heure et minute)
            $exactStartTime = Carbon::parse($date . ' ' . $time . ':00');
            $exactEndTime = $exactStartTime->copy()->addMinute(); // +1 minute pour avoir la plage exacte
            
            // Vérifier les cours où l'élève est l'étudiant principal (student_id)
            $conflictingLessonsAsMain = Lesson::where('student_id', $studentId)
                ->where('start_time', '>=', $exactStartTime)
                ->where('start_time', '<', $exactEndTime)
                ->where('status', '!=', 'cancelled') // Ignorer les cours annulés
                ->exists();
            
            if ($conflictingLessonsAsMain) {
                throw new \Exception("Cet élève a déjà un cours programmé à cette heure ({$time}).");
            }
            
            // Vérifier les cours où l'élève est dans la relation many-to-many (students)
            $conflictingLessonsAsSecondary = Lesson::whereHas('students', function ($query) use ($studentId) {
                    $query->where('students.id', $studentId);
                })
                ->where('start_time', '>=', $exactStartTime)
                ->where('start_time', '<', $exactEndTime)
                ->where('status', '!=', 'cancelled') // Ignorer les cours annulés
                ->exists();
            
            if ($conflictingLessonsAsSecondary) {
                throw new \Exception("Cet élève a déjà un cours programmé à cette heure ({$time}).");
            }
            
        } catch (\Exception $e) {
            // Si c'est notre exception de conflit, la propager
            if (str_contains($e->getMessage(), 'déjà un cours programmé')) {
                throw $e;
            }
            // Sinon, logger et continuer (pour ne pas bloquer si erreur technique)
            Log::warning("Erreur lors de la vérification de conflit horaire pour l'élève: " . $e->getMessage());
        }
    }

    /**
     * Modifier la relation cours-abonnement (lier ou délier un cours d'un abonnement)
     */
    public function updateSubscription(Request $request, string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            
            // Seuls les clubs peuvent modifier cette relation
            if ($user->role !== 'club') {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé aux clubs'
                ], 403);
            }

            $query = Lesson::query();
            $this->applyLessonAccessScope($query, $user);
            $lesson = $query->findOrFail($id);

            $validated = $request->validate([
                'deduct_from_subscription' => 'required|boolean',
                'force_deduction' => 'sometimes|boolean',
            ]);

            $deductFromSubscription = $validated['deduct_from_subscription'];

            // Lier explicitement = déduire : sinon une ancienne « séance libre » serait refusée par consumeLesson.
            $lesson->forceFill(['deduct_from_subscription' => (bool) $deductFromSubscription])->saveQuietly();

            $subscriptionLink = $this->syncLessonSubscriptionLink(
                $lesson,
                (bool) $deductFromSubscription,
                (bool) ($validated['force_deduction'] ?? false)
            );
            Log::info('Relation cours-abonnement mise à jour', ['lesson_id' => $lesson->id] + $subscriptionLink);

            // Recharger les relations
            $lesson->load([
                'teacher.user',
                'student.user',
                'courseType',
                'location',
                'subscriptionInstances.subscription.template',
            ]);

            $this->lessonActionLogService->log(
                $lesson,
                $deductFromSubscription
                    ? LessonActionLog::ACTION_SUBSCRIPTION_LINKED
                    : LessonActionLog::ACTION_SUBSCRIPTION_UNLINKED,
                $user,
                'club',
                subscriptionInstanceId: $this->lessonActionLogService->resolvePrimarySubscriptionInstanceId($lesson),
            );

            return response()->json([
                'success' => true,
                'data' => $lesson,
                'message' => $subscriptionLink['message'] ?? 'Relation cours-abonnement modifiée avec succès',
                'subscription_link' => $subscriptionLink,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé'
            ], 404);
        } catch (\Exception $e) {
            Log::error("Erreur updateSubscription: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la modification de la relation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Aligne le rattachement d'un cours sur « déduire d'un abonnement ».
     * - true : rattache au carnet de l'élève qui couvre le cours à sa date (ordre chronologique
     *   des carnets, place disponible, bon type de cours) ; sans carnet possible, le cours reste
     *   non déduit et le message l'explique ;
     * - true + $force (choix explicite du club) : sans place disponible, rattache quand même au
     *   premier carnet du bon type valide à la date (même terminé), en dépassement ;
     * - false : détache le cours et recalcule les carnets concernés.
     *
     * Jamais de rattachement un jour de fermeture ni pour une séance libre (invariants de consumeLesson).
     *
     * @return array{linked: bool, forced: bool, can_force: bool, subscription_instance_id: ?int, message: ?string}
     */
    private function syncLessonSubscriptionLink(Lesson $lesson, bool $deduct, bool $force = false): array
    {
        $result = fn (bool $linked, ?int $instanceId = null, ?string $message = null, bool $forced = false, bool $canForce = false) => [
            'linked' => $linked,
            'forced' => $forced,
            'can_force' => $canForce,
            'subscription_instance_id' => $instanceId,
            'message' => $message,
        ];

        if (! $deduct) {
            $instanceIds = $lesson->subscriptionInstances()->pluck('subscription_instances.id')->all();
            if ($instanceIds !== []) {
                $lesson->subscriptionInstances()->detach();
                foreach (SubscriptionInstance::whereIn('id', $instanceIds)->get() as $instance) {
                    $instance->recalculateLessonsUsed();
                }
            }

            return $result(false);
        }

        $existing = $lesson->subscriptionInstances()->first();
        if ($existing) {
            return $result(true, (int) $existing->id);
        }

        $studentIds = array_values(array_unique(array_filter(array_map('intval', array_merge(
            $lesson->student_id ? [(int) $lesson->student_id] : [],
            $lesson->students()->pluck('students.id')->all()
        )))));
        $asOf = $lesson->start_time ? Carbon::parse($lesson->start_time) : Carbon::now();
        // Cloisonnement : sans club sur le cours, jamais de recherche tous clubs confondus.
        $clubId = $lesson->club_id ? (int) $lesson->club_id : (Auth::user()?->getFirstClub()?->id ?: null);
        if ($clubId === null) {
            return $result(false, null, 'Cours non déduit : club du cours inconnu.');
        }
        $lastError = null;
        $fullInstance = null;

        foreach ($studentIds as $studentId) {
            $instance = SubscriptionInstance::findActiveSubscriptionForLesson($studentId, (int) $lesson->course_type_id, $clubId, $asOf);
            if ($instance) {
                $linked = $this->tryConsumeLesson($instance, $lesson, false, $lastError);
                if ($linked) {
                    return $result(true, (int) $instance->id);
                }

                continue;
            }
            // Carnet du bon type mais sans place (actif ou terminé) : candidat au forçage.
            $fullInstance ??= SubscriptionInstance::findActiveSubscriptionForLesson($studentId, (int) $lesson->course_type_id, $clubId, $asOf, true, [], true);
        }

        if ($force && $fullInstance) {
            if ($this->tryConsumeLesson($fullInstance, $lesson, true, $lastError)) {
                Log::info('Déduction forcée d\'un cours (dépassement de carnet)', [
                    'lesson_id' => $lesson->id,
                    'subscription_instance_id' => $fullInstance->id,
                    'user_id' => Auth::id(),
                ]);

                return $result(true, (int) $fullInstance->id, 'Cours déduit en dépassement de l’abonnement (forcé).', true);
            }
        }

        $message = $lastError
            ? "Cours non déduit : {$lastError}"
            : ($fullInstance
                ? 'Cours non déduit : l’abonnement de l’élève n’a plus de place disponible (vous pouvez forcer la déduction).'
                : 'Cours non déduit : aucun abonnement actif ne couvre ce cours.');

        return $result(false, null, $message, false, $fullInstance !== null && ! $force);
    }

    /** consumeLesson + vérification du rattachement effectif (jour de fermeture, séance libre : refus silencieux). */
    private function tryConsumeLesson(SubscriptionInstance $instance, Lesson $lesson, bool $force, ?string &$error): bool
    {
        try {
            $instance->consumeLesson($lesson->fresh(), $force);
        } catch (\Exception $e) {
            $error = $e->getMessage();

            return false;
        }

        if ($lesson->subscriptionInstances()->where('subscription_instances.id', $instance->id)->exists()) {
            return true;
        }
        $error = $lesson->deduct_from_subscription === false
            ? 'séance libre (non incluse dans l’abonnement).'
            : 'jour de fermeture du club : le cours n’est pas décompté.';

        return false;
    }

    /**
     * Récupérer les cours occupant un créneau donné
     * Utilisé pour afficher les conflits quand un créneau est plein
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function getSlotOccupants(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'date' => 'required|date',
                'time' => 'required|date_format:H:i',
                'duration' => 'nullable|integer|min:15|max:480',
                'teacher_id' => 'nullable|integer|exists:teachers,id',
            ]);

            $user = Auth::user();
            $club = $user->getFirstClub();
            
            if (!$club) {
                return response()->json([
                    'success' => false,
                    'message' => 'Club non trouvé'
                ], 404);
            }

            $date = Carbon::parse($validated['date']);
            $time = $validated['time'];
            $duration = (int) ($validated['duration'] ?? 60);
            $teacherId = $validated['teacher_id'] ?? null;
            
            $startDateTime = Carbon::parse($validated['date'] . ' ' . $time);
            $endDateTime = $startDateTime->copy()->addMinutes($duration);
            $dayOfWeek = $startDateTime->dayOfWeek;

            // Récupérer le créneau ouvert correspondant
            $openSlot = ClubOpenSlot::where('club_id', $club->id)
                ->where('day_of_week', $dayOfWeek)
                ->where('start_time', '<=', $time)
                ->where('end_time', '>', $time)
                ->first();

            $maxSlots = $openSlot ? ($openSlot->max_slots ?? 1) : 1;
            $maxCapacity = $openSlot ? ($openSlot->max_capacity ?? null) : null;

            // Récupérer les cours qui chevauchent ce créneau
            $query = Lesson::where('club_id', $club->id)
                ->whereDate('start_time', $date->format('Y-m-d'))
                ->where('status', '!=', 'cancelled')
                ->with([
                    'teacher.user',
                    'student.user',
                    'students.user',
                    'courseType',
                    'subscriptionInstances.subscription.template'
                ]);

            // Si un enseignant est spécifié, filtrer par enseignant
            if ($teacherId) {
                $query->where('teacher_id', $teacherId);
            }

            $allLessonsOfDay = $query->get();

            // Filtrer pour ne garder que les cours qui chevauchent vraiment
            $overlappingLessons = $allLessonsOfDay->filter(function ($lesson) use ($startDateTime, $endDateTime) {
                $lessonStart = Carbon::parse($lesson->start_time);
                $lessonDuration = (int) ($lesson->courseType?->duration_minutes ?? $lesson->duration ?? 60);
                $lessonEnd = $lessonStart->copy()->addMinutes($lessonDuration);

                // Chevauchement : le nouveau cours chevauche si :
                // - Il commence avant la fin du cours existant ET
                // - Il se termine après le début du cours existant
                return $startDateTime < $lessonEnd && $endDateTime > $lessonStart;
            });

            // Enrichir les données des cours
            $lessonsData = $overlappingLessons->map(function ($lesson) {
                $studentName = null;
                
                // Récupérer le nom de l'élève (relation directe ou many-to-many)
                if ($lesson->student && $lesson->student->user) {
                    $studentName = $lesson->student->user->name;
                } elseif ($lesson->student) {
                    $studentName = trim(($lesson->student->first_name ?? '') . ' ' . ($lesson->student->last_name ?? ''));
                } elseif ($lesson->students->count() > 0) {
                    $studentName = $lesson->students->map(function ($s) {
                        return $s->user?->name ?? trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
                    })->filter()->join(', ');
                }

                // Vérifier si le cours fait partie d'un abonnement
                $subscriptionInstance = $lesson->subscriptionInstances->first();
                $hasSubscription = $subscriptionInstance !== null;
                $subscriptionName = $hasSubscription 
                    ? ($subscriptionInstance->subscription?->template?->name ?? 'Abonnement')
                    : null;

                $duration = (int) ($lesson->courseType?->duration_minutes ?? $lesson->duration ?? 60);
                
                return [
                    'id' => $lesson->id,
                    'start_time' => $lesson->start_time,
                    'end_time' => Carbon::parse($lesson->start_time)
                        ->addMinutes($duration)
                        ->toDateTimeString(),
                    'duration' => $duration,
                    'status' => $lesson->status,
                    'teacher_name' => $lesson->teacher?->user?->name ?? 'Non assigné',
                    'teacher_id' => $lesson->teacher_id,
                    'student_name' => $studentName ?: 'Élève non défini',
                    'student_id' => $lesson->student_id,
                    'course_type_name' => $lesson->courseType?->name ?? 'Cours',
                    'course_type_id' => $lesson->course_type_id,
                    'has_subscription' => $hasSubscription,
                    'subscription_name' => $subscriptionName,
                    'subscription_instance_id' => $subscriptionInstance?->id,
                    'price' => $lesson->price,
                ];
            })->values();

            // Calculer si le créneau est plein
            $isSlotFull = $overlappingLessons->count() >= $maxSlots;

            return response()->json([
                'success' => true,
                'data' => [
                    'lessons' => $lessonsData,
                    'slot_info' => [
                        'date' => $date->format('Y-m-d'),
                        'time' => $time,
                        'day_of_week' => $dayOfWeek,
                        'max_slots' => $maxSlots,
                        'max_capacity' => $maxCapacity,
                        'current_count' => $overlappingLessons->count(),
                        'is_full' => $isSlotFull,
                        'available_slots' => max(0, $maxSlots - $overlappingLessons->count()),
                    ]
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error("Erreur getSlotOccupants: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des cours du créneau',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Prévisualise les cours impactés par une suppression/annulation (club).
     */
    public function deletionPreview(Request $request, string $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'cancel_scope' => 'required|in:single,all_future',
                'action' => 'sometimes|in:cancel,delete',
            ]);

            $user = Auth::user();
            $club = $user->getFirstClub();

            if (! $club) {
                return response()->json([
                    'success' => false,
                    'message' => 'Club non trouvé',
                ], 404);
            }

            // withTrashed : le planning club affiche les soft-deleted ; sans cela → 404 « Cours non trouvé »
            $lesson = Lesson::withTrashed()->where('club_id', $club->id)->findOrFail($id);
            $action = $validated['action'] ?? 'delete';

            if ($action === 'cancel' && $lesson->trashed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Impossible d\'annuler un cours déjà archivé. Réactivez-le ou supprimez les séances futures encore actives.',
                ], 422);
            }

            $preview = $this->lessonDeletionService->previewDeletion(
                $lesson,
                $validated['cancel_scope'],
                $action
            );

            if ($validated['cancel_scope'] === 'all_future' && $preview['target_student_id'] === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Impossible d\'identifier l\'élève cible pour les séances futures. Sélectionnez les cours manuellement.',
                    'data' => $preview,
                ], 422);
            }

            return response()->json([
                'success' => true,
                'data' => $preview,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé',
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur deletionPreview: ' . $e->getMessage(), [
                'lesson_id' => $id,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la prévisualisation',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function cancelWithFuture(Request $request, string $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'cancel_scope' => 'required|in:single,all_future',
                'action' => 'required|in:cancel,delete',
                'reason' => 'nullable|string|max:500',
                'lesson_ids' => 'sometimes|array',
                'lesson_ids.*' => 'integer|exists:lessons,id',
            ]);

            $user = Auth::user();
            $club = $user->getFirstClub();
            
            if (!$club) {
                return response()->json([
                    'success' => false,
                    'message' => 'Club non trouvé'
                ], 404);
            }

            // withTrashed : aligné sur le planning club (cours soft-deleted toujours visibles)
            $lesson = Lesson::withTrashed()->where('club_id', $club->id)->findOrFail($id);
            $cancelScope = $validated['cancel_scope'];
            $action = $validated['action'];
            $reason = $validated['reason'] ?? ($action === 'delete' ? 'Supprimé définitivement par le club' : 'Annulé par le club');

            if ($action === 'cancel' && $lesson->trashed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Impossible d\'annuler un cours déjà archivé. Réactivez-le ou supprimez les séances futures encore actives.',
                ], 422);
            }

            $explicitLessonIds = isset($validated['lesson_ids']) ? array_map('intval', $validated['lesson_ids']) : null;
            $targetStudentId = $this->lessonDeletionService->resolveParticipantStudentId($lesson);

            if ($cancelScope === 'all_future' && $targetStudentId === null && ($explicitLessonIds === null || $explicitLessonIds === [])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Impossible d\'identifier l\'élève cible. Précisez les cours à traiter (lesson_ids).',
                ], 422);
            }

            try {
                $lessonsToProcess = $this->lessonDeletionService->resolveLessonsToProcess(
                    $lesson,
                    $cancelScope,
                    $action,
                    $explicitLessonIds,
                    $targetStudentId
                );
            } catch (\InvalidArgumentException $e) {
                if ((int) $e->getCode() === 422) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 422);
                }

                throw $e;
            }

            $processedCount = 0;
            $skippedArchivedCount = 0;
            $processedLessons = [];
            $newlyCancelledLessonIds = [];
            // Snapshot avant forceDelete : évite qu’un placeholder réapparaisse au même créneau
            $hardDeleteAnchor = $action === 'delete' ? [
                'club_id' => (int) $lesson->club_id,
                'student_id' => $lesson->student_id ? (int) $lesson->student_id : null,
                'teacher_id' => $lesson->teacher_id ? (int) $lesson->teacher_id : null,
                'start' => Carbon::parse($lesson->start_time),
                'end' => Carbon::parse($lesson->end_time),
            ] : null;

            foreach ($lessonsToProcess as $lessonToProcess) {
                $isCascade = $lessonToProcess->id !== $lesson->id;
                if ($action === 'delete') {
                    $lessonId = $lessonToProcess->id;
                    $this->lessonActionLogService->log(
                        $lessonToProcess,
                        $isCascade ? LessonActionLog::ACTION_DELETED_CASCADE : LessonActionLog::ACTION_DELETED,
                        $user,
                        'club',
                        meta: ['reason' => $reason, 'cancel_scope' => $cancelScope],
                    );
                    if (! $lessonToProcess->trashed()) {
                        $this->releaseSubscriptionLesson($lessonToProcess);
                    }
                    // forceDelete : disparaît du planning (plus de carte « Supprimé » résiduelle)
                    $lessonToProcess->forceDelete();
                    $processedCount++;
                    $processedLessons[] = $lessonId;
                } else {
                    if ($lessonToProcess->trashed()) {
                        $skippedArchivedCount++;
                        $processedLessons[] = $lessonToProcess->id;
                        continue;
                    }
                    if ($lessonToProcess->status === 'cancelled') {
                        $currentNotes = $lessonToProcess->notes ?? '';
                        $newNote = $lessonToProcess->id === $lesson->id
                            ? '[Annulé] ' . $reason
                            : '[Annulé en cascade] ' . $reason;
                        if (! str_contains($currentNotes, $newNote)) {
                            $lessonToProcess->notes = ($currentNotes ? $currentNotes . "\n" : '') . $newNote;
                            $lessonToProcess->save();
                        }
                    } else {
                        LessonCancellationAudit::applyToLesson($lessonToProcess, $user, 'club', true);
                        $this->applyClubSubscriptionReleaseOnCancellation($lessonToProcess);
                        if ($lessonToProcess->id === $lesson->id) {
                            $lessonToProcess->status = 'cancelled';
                            $lessonToProcess->notes = ($lessonToProcess->notes ? $lessonToProcess->notes . "\n" : '') . '[Annulé] ' . $reason;
                        } else {
                            $lessonToProcess->status = 'cancelled';
                            $lessonToProcess->notes = ($lessonToProcess->notes ? $lessonToProcess->notes . "\n" : '') . '[Annulé en cascade] ' . $reason;
                        }
                        $lessonToProcess->save();
                        $this->releaseSubscriptionLesson($lessonToProcess);
                        $newlyCancelledLessonIds[] = $lessonToProcess->id;
                        $this->lessonActionLogService->log(
                            $lessonToProcess,
                            $isCascade ? LessonActionLog::ACTION_CANCELLED_CASCADE : LessonActionLog::ACTION_CANCELLED,
                            $user,
                            'club',
                            meta: ['reason' => $reason, 'cancel_scope' => $cancelScope],
                        );
                    }

                    $processedCount++;
                    $processedLessons[] = $lessonToProcess->id;
                }
            }

            if ($action === 'cancel' && count($newlyCancelledLessonIds) > 0) {
                $this->sendClubPlanningCancellationNotifications(
                    array_values(array_unique($newlyCancelledLessonIds)),
                    $reason,
                    $user
                );
            }

            if ($action === 'delete' && $processedCount > 0 && $hardDeleteAnchor !== null) {
                $this->suppressRecurringPlaceholderAfterHardDelete(
                    $hardDeleteAnchor,
                    $cancelScope,
                    $reason
                );
            }

            if ($processedCount === 0 && $skippedArchivedCount > 0) {
                $message = $skippedArchivedCount === 1
                    ? 'Cours déjà archivé (conservé pour audit au planning)'
                    : "{$skippedArchivedCount} cours déjà archivés (conservés pour audit au planning)";
            } else {
                $actionText = $action === 'delete' ? 'supprimé' : 'annulé';
                $message = $processedCount === 1
                    ? "Cours {$actionText} avec succès"
                    : "{$processedCount} cours {$actionText}s avec succès";
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'processed_count' => $processedCount,
                    'skipped_archived_count' => $skippedArchivedCount,
                    'processed_lesson_ids' => $processedLessons,
                    'cancelled_lesson_ids' => $action === 'cancel' ? $processedLessons : [],
                    'action' => $action,
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cours non trouvé'
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error("Erreur cancelWithFuture: " . $e->getMessage(), [
                'lesson_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'annulation du cours',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Après forceDelete : empêche le placeholder « carte blanche » de réapparaître
     * (skip une date, ou tronque la série pour all_future).
     *
     * @param  array{club_id:int,student_id:?int,teacher_id:?int,start:Carbon,end:Carbon}  $anchor
     */
    private function suppressRecurringPlaceholderAfterHardDelete(array $anchor, string $cancelScope, string $reason): void
    {
        if (! $anchor['student_id'] || ! $anchor['teacher_id']) {
            return;
        }

        /** @var Carbon $start */
        $start = $anchor['start'];
        $ymd = $start->toDateString();
        $startTime = $start->format('H:i:s');
        $endTime = $anchor['end']->format('H:i:s');
        $dayOfWeek = (int) $start->dayOfWeek;

        $slots = SubscriptionRecurringSlot::query()
            ->where('status', 'active')
            ->where('student_id', $anchor['student_id'])
            ->where('teacher_id', $anchor['teacher_id'])
            ->where('day_of_week', $dayOfWeek)
            ->whereTime('start_time', $startTime)
            ->whereTime('end_time', $endTime)
            ->whereDate('start_date', '<=', $ymd)
            ->whereDate('end_date', '>=', $ymd)
            ->whereHas('subscriptionInstance.subscription', function ($q) use ($anchor) {
                $q->where('club_id', $anchor['club_id']);
            })
            ->get();

        foreach ($slots as $slot) {
            if ($cancelScope === 'all_future') {
                $slot->truncateFromDate($start->copy()->startOfDay(), $reason);
            } else {
                $slot->skipOccurrenceDate($ymd, $reason);
            }
        }
    }

    /**
     * Annulation club : libère explicitement la place abonnement (ne compte pas dans l'abo).
     */
    private function applyClubSubscriptionReleaseOnCancellation(Lesson $lesson): void
    {
        if (! Schema::hasColumn('lessons', 'cancellation_count_in_subscription')) {
            return;
        }

        $lesson->cancellation_count_in_subscription = false;
    }

    /**
     * Restreint une requête Lesson selon le rôle de l'utilisateur connecté.
     */
    private function applyLessonAccessScope($query, User $user): void
    {
        if ($user->role === 'teacher') {
            $query->whereHas('teacher', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            });
        } elseif ($user->role === 'student') {
            $householdIds = $user->getHouseholdStudentIds();
            if ($householdIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->forParticipantStudents($householdIds);
            }
        } elseif ($user->role === 'club') {
            $club = $user->getFirstClub();
            if ($club) {
                $query->where('club_id', $club->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }
    }

    /**
     * Libérer un cours d'un abonnement (décrémente lessons_used)
     */
    private function releaseSubscriptionLesson(Lesson $lesson): void
    {
        try {
            SubscriptionInstance::recalculateForCancelledLesson($lesson);
        } catch (\Exception $e) {
            Log::warning("Erreur lors de la libération de l'abonnement: " . $e->getMessage());
        }
    }
}
