<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionInstance extends Model
{
    use HasFactory;

    protected $fillable = [
        'subscription_id',
        'lessons_used',
        'manual_lessons_used',
        'lessons_used_reset_at',
        'started_at',
        'expires_at',
        'status',
        'is_last_subscription',
        'stripe_checkout_session_id',
        // Champs pour le calcul des commissions
        'est_legacy',
        'date_paiement',
        'montant',
        'teacher_id',
    ];

    protected $casts = [
        'lessons_used' => 'integer',
        'manual_lessons_used' => 'integer',
        'lessons_used_reset_at' => 'datetime',
        'started_at' => 'date',
        'expires_at' => 'date',
        'est_legacy' => 'boolean',
        'is_last_subscription' => 'boolean',
        'date_paiement' => 'date',
        'montant' => 'decimal:2',
    ];

    /**
     * Champs calculés exposés en JSON (remaining_lessons = alias historique de remaining_consumed).
     *
     * @var list<string>
     */
    protected $appends = [
        'remaining_lessons',
        'remaining_consumed',
        'remaining_bookable',
    ];

    /**
     * Boot method pour calculer automatiquement expires_at si non fourni
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($instance) {
            // Si expires_at n'est pas défini, le calculer depuis validity_months du template
            if (! $instance->expires_at && $instance->subscription && $instance->subscription->validity_months) {
                $startDate = $instance->started_at ? Carbon::parse($instance->started_at) : Carbon::now();
                $instance->expires_at = $startDate->copy()->addMonths($instance->subscription->validity_months);
            }
        });
    }

    /**
     * L'abonnement (modèle) associé
     */
    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * L'enseignant qui doit recevoir la commission pour cet abonnement
     */
    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * Les élèves qui partagent cet abonnement (relation many-to-many)
     */
    public function students()
    {
        return $this->belongsToMany(Student::class, 'subscription_instance_students', 'subscription_instance_id', 'student_id')
            ->withTimestamps();
    }

    /**
     * Cet abonnement et les autres abonnements de l'élève dans le même club.
     *
     * Une série bascule sur le carnet suivant (rollover) : ses cours futurs et la série elle-même
     * peuvent donc porter un autre abonnement que le cours modifié. « Tous les cours futurs » doit
     * les retrouver tous.
     *
     * @return list<int>
     */
    public function idsWithSameStudentInClub(int $studentId): array
    {
        $ids = [(int) $this->id];
        $clubId = (int) ($this->subscription?->club_id ?? 0);
        if ($clubId <= 0) {
            return $ids;
        }

        $others = static::query()
            ->whereHas('subscription', fn ($q) => $q->where('club_id', $clubId))
            ->whereHas('students', fn ($q) => $q->where('students.id', $studentId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique([...$ids, ...$others]));
    }

    /**
     * Les cours consommés dans le cadre de cet abonnement
     */
    public function lessons()
    {
        return $this->belongsToMany(Lesson::class, 'subscription_lessons', 'subscription_instance_id', 'lesson_id')
            ->withTimestamps();
    }

    /**
     * Les créneaux récurrents bloqués pour cet abonnement (ancien modèle)
     */
    public function legacyRecurringSlots()
    {
        return $this->hasMany(SubscriptionRecurringSlot::class);
    }

    /**
     * Les créneaux récurrents (nouveau modèle) liés à cet abonnement
     */
    public function recurringSlotSubscriptions()
    {
        return $this->hasMany(RecurringSlotSubscription::class);
    }

    /**
     * Calcule automatiquement lessons_used en comptant les cours réellement consommés
     * (passés + annulations tardives comptées ; exclut les futurs et annulations libérées).
     *
     * ⚠️ IMPORTANT : manual_lessons_used est toujours ajouté (cours pré-digitalisation).
     */
    public function recalculateLessonsUsed(): void
    {
        $consumedLessons = $this->getConsumedLessonsCount();
        $oldValue = $this->lessons_used;
        $manualLessonsUsed = $this->resolveManualLessonsUsed();
        $newLessonsUsed = $manualLessonsUsed + $consumedLessons;

        \Log::info("🔍 Recalcul lessons_used pour subscription_instance {$this->id}", [
            'old_lessons_used' => $oldValue,
            'manual_lessons_used' => $manualLessonsUsed,
            'consumed_lessons' => $consumedLessons,
            'new_calculated' => $newLessonsUsed,
            'will_update' => ($oldValue !== $newLessonsUsed),
            'subscription_id' => $this->subscription_id,
            'subscription_instance_id' => $this->id,
        ]);

        if ($this->lessons_used !== $newLessonsUsed) {
            $this->lessons_used = $newLessonsUsed;
            $this->saveQuietly();

            \Log::info("✅ Lessons_used recalculé avec base manuelle pour subscription_instance {$this->id}", [
                'old_value' => $oldValue,
                'manual_lessons_used' => $manualLessonsUsed,
                'consumed_lessons' => $consumedLessons,
                'new_value' => $newLessonsUsed,
            ]);

            $this->checkAndUpdateStatus();
        }
    }

    /**
     * Cours passés consommés + annulations tardives comptées (pivot conservé).
     * Source de vérité pour lessons_used = manual_lessons_used + ce compteur.
     * Borné à « maintenant », contrairement à {@see getAttachedCountableLessonsCount()} sans argument
     * qui compte aussi les réservations futures.
     */
    public function getConsumedLessonsCount(): int
    {
        return $this->getAttachedCountableLessonsCount(Carbon::now());
    }

    /**
     * Cours attachés qui comptent dans la capacité.
     * - pending/confirmed/completed : bornés à $asOf si fourni, sinon **tous** (réservations futures incluses)
     * - cancelled + cancellation_count_in_subscription : toujours (crédit déjà perdu), sauf si antérieur à la correction
     * - soft-deleted : jamais
     *
     * Sans `$asOf`, la question posée est « combien de places sont prises ? » : une réservation
     * future en occupe une (cf. docs/SUBSCRIPTION_REMAINING_LESSONS.md). Le décompte *consommé*,
     * lui, est borné à maintenant et passe explicitement par {@see getConsumedLessonsCount()}.
     *
     * Après une correction manuelle (`lessons_used_reset_at`), seul ce qui survient ensuite compte :
     * cours débutant après la correction, annulations tardives prononcées après elle. Le reste est
     * déjà inclus dans manual_lessons_used.
     */
    public function getAttachedCountableLessonsCount(?\Carbon\CarbonInterface $asOf = null): int
    {
        $asOf = $asOf !== null ? Carbon::parse($asOf) : null;
        $hasCountColumn = $this->lessonsHaveCancellationCountColumn();
        $resetAt = $this->lessons_used_reset_at;
        $hasCancelledAtColumn = $resetAt !== null && $this->lessonsHaveCancelledAtColumn();

        return (int) $this->buildAttachedLessonsQuery()
            ->whereNull('lessons.deleted_at')
            ->where(function ($q) use ($asOf, $hasCountColumn, $resetAt, $hasCancelledAtColumn) {
                $q->where(function ($q2) use ($asOf, $resetAt) {
                    $q2->whereIn('lessons.status', ['pending', 'confirmed', 'completed']);

                    if ($asOf !== null) {
                        $q2->where('lessons.start_time', '<=', $asOf);
                    }

                    if ($resetAt !== null) {
                        $q2->where('lessons.start_time', '>', $resetAt);
                    }

                    // Jour de congé club : le cours n'a pas eu lieu, même si un lien a survécu
                    // ou a été recréé après la fermeture (recalcul, rattachement rétroactif).
                    app(\App\Services\ClubClosureDayService::class)->excludeClosedDaysFromQuery($q2);
                });

                if ($hasCountColumn) {
                    $q->orWhere(function ($q2) use ($resetAt, $hasCancelledAtColumn) {
                        $q2->where('lessons.status', 'cancelled')
                            ->where('lessons.cancellation_count_in_subscription', true);

                        if ($resetAt !== null) {
                            // Date d'annulation si connue, sinon date du cours (annulations antérieures à l'audit)
                            $q2->where(function ($q3) use ($resetAt, $hasCancelledAtColumn) {
                                if ($hasCancelledAtColumn) {
                                    $q3->where('lessons.cancelled_at', '>', $resetAt)
                                        ->orWhere(function ($q4) use ($resetAt) {
                                            $q4->whereNull('lessons.cancelled_at')
                                                ->where('lessons.start_time', '>', $resetAt);
                                        });
                                } else {
                                    $q3->where('lessons.start_time', '>', $resetAt);
                                }
                            });
                        }
                    });
                }
            })
            ->count();
    }

    /**
     * Corrige le nombre de cours utilisés à la date du jour : la valeur saisie devient la base,
     * seuls les cours postérieurs s'y ajouteront (l'historique antérieur n'est plus recompté).
     */
    public function resetLessonsUsedAt(int $lessonsUsed, ?\Carbon\CarbonInterface $at = null): void
    {
        $this->manual_lessons_used = max(0, $lessonsUsed);
        $this->lessons_used_reset_at = $at !== null ? Carbon::parse($at) : Carbon::now();
        $this->lessons_used = $this->manual_lessons_used + $this->getConsumedLessonsCount();
    }

    private function lessonsHaveCancelledAtColumn(): bool
    {
        static $cached = null;

        if ($cached === null) {
            $cached = \Illuminate\Support\Facades\Schema::hasColumn('lessons', 'cancelled_at');
        }

        return $cached;
    }

    private function lessonsHaveCancellationCountColumn(): bool
    {
        static $cached = null;

        if ($cached === null) {
            $cached = \Illuminate\Support\Facades\Schema::hasColumn('lessons', 'cancellation_count_in_subscription');
        }

        return $cached;
    }

    private function resolveTotalAvailableLessons(): int
    {
        return (int) ($this->subscription?->total_available_lessons ?? 0);
    }

    /**
     * Places restantes pour attacher un nouveau cours.
     * Avec $asOf, seuls les cours jusqu'à cette date comptent (plafond appliqué à l'attachement :
     * un cours du 15 mars n'entre en concurrence qu'avec ceux qui le précèdent).
     * Sans $asOf, toutes les réservations attachées comptent, y compris futures.
     */
    public function getRemainingAttachmentSlots(?\Carbon\CarbonInterface $asOf = null): int
    {
        $total = $this->resolveTotalAvailableLessons();
        $manual = $this->resolveManualLessonsUsed();
        $attached = $this->getAttachedCountableLessonsCount($asOf);

        return max(0, $total - $manual - $attached);
    }

    /**
     * Capacité restante pour planifier des cours récurrents (génération auto).
     * Fallback illimité si le total est indéterminé (legacy sans template).
     */
    public function resolveRemainingAttachmentSlotsForPlanning(): int
    {
        $instance = $this->fresh();
        $total = $instance->resolveTotalAvailableLessons();

        // Legacy / total indéterminé : ne pas bloquer la génération (comportement historique).
        // Le repli doit valoir aussi quand des cours sont déjà attachés : un abonnement sans template
        // ayant déjà servi a toujours une capacité inconnue, pas une capacité nulle — sinon toute
        // régénération de série (changement d'intervalle, déplacement) échoue avec 0 cours généré.
        if ($total <= 0) {
            return PHP_INT_MAX;
        }

        return $instance->getRemainingAttachmentSlots();
    }

    /** Nombre total de cours du carnet (cours offerts compris) ; 0 si indéterminé (legacy). */
    public function getTotalCapacity(): int
    {
        return $this->resolveTotalAvailableLessons();
    }

    /** Capacité connue (template ou total renseigné) ; sinon abonnement legacy à capacité indéterminée. */
    public function hasDeterminedCapacity(): bool
    {
        return $this->resolveTotalAvailableLessons() > 0;
    }

    private function buildAttachedLessonsQuery()
    {
        $subscriptionStudentIds = $this->students()->pluck('students.id')->map(fn ($id) => (int) $id)->all();

        $query = \Illuminate\Support\Facades\DB::table('subscription_lessons')
            ->join('lessons', 'subscription_lessons.lesson_id', '=', 'lessons.id')
            ->where('subscription_lessons.subscription_instance_id', $this->id);

        if ($subscriptionStudentIds !== []) {
            $query->where(function ($q) use ($subscriptionStudentIds) {
                $q->whereIn('lessons.student_id', $subscriptionStudentIds)
                    ->orWhereExists(function ($sub) use ($subscriptionStudentIds) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('lesson_student')
                            ->whereColumn('lesson_student.lesson_id', 'lessons.id')
                            ->whereIn('lesson_student.student_id', $subscriptionStudentIds);
                    })
                    ->orWhere(function ($q2) {
                        $q2->whereNull('lessons.student_id')
                            ->whereNotExists(function ($sub) {
                                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('lesson_student')
                                    ->whereColumn('lesson_student.lesson_id', 'lessons.id');
                            });
                    });
            });
        }

        return $query;
    }

    private function resolveManualLessonsUsed(): int
    {
        return max(0, (int) ($this->manual_lessons_used ?? 0));
    }

    /**
     * Cours restants non encore consommés (hors réservations futures).
     * Alias historique : préférer remaining_consumed pour la sémantique explicite.
     */
    public function getRemainingLessonsAttribute(): int
    {
        return $this->remaining_consumed;
    }

    /**
     * Cours restants non consommés (passés débités + manual déjà dans lessons_used).
     */
    public function getRemainingConsumedAttribute(): int
    {
        $total = $this->resolveTotalAvailableLessons();

        return max(0, $total - $this->lessons_used);
    }

    /**
     * Places encore réservables : les cours futurs déjà attachés bloquent la réservation.
     */
    public function getRemainingBookableAttribute(): int
    {
        return $this->getRemainingAttachmentSlots();
    }

    /**
     * Détecte un dépassement : plus de cours passés consommés que la capacité nette.
     *
     * @return array{consumed: int, capacity: int, max_attachable: int, past_exceeds_capacity: bool}
     */
    public function getPastOverflowInfo(): array
    {
        $capacity = $this->resolveTotalAvailableLessons();
        $manual = $this->resolveManualLessonsUsed();
        $maxAttachable = max(0, $capacity - $manual);
        $consumed = $this->getConsumedLessonsCount();

        return [
            'consumed' => $consumed,
            'capacity' => $capacity,
            'max_attachable' => $maxAttachable,
            'past_exceeds_capacity' => $consumed > $maxAttachable,
        ];
    }

    /**
     * Pourcentage d'utilisation
     *
     * ⚠️ Ne recalcule PAS automatiquement pour préserver les valeurs manuelles.
     * Le recalcul se fait automatiquement lors de l'ajout/suppression de cours via les observers.
     */
    public function getUsagePercentageAttribute()
    {
        // Utiliser directement lessons_used sans recalculer pour préserver les valeurs manuelles
        // Le recalcul se fait automatiquement quand des cours sont attachés/détachés
        $total = $this->resolveTotalAvailableLessons();
        if ($total === 0) {
            return 0;
        }

        return round(($this->lessons_used / $total) * 100, 1);
    }

    /**
     * Borne de fin des séries récurrentes rattachées à cet abonnement.
     *
     * Seul un « dernier abonnement » arrête la récurrence à son expiration. Sinon : aucune borne,
     * la série reste ouverte (horizon glissant) et seuls les cours couverts par un abonnement
     * sont créés — le reste n'est qu'une prévisualisation.
     */
    public function recurrenceEndBoundary(): ?Carbon
    {
        return $this->is_last_subscription && $this->expires_at
            ? Carbon::parse($this->expires_at)
            : null;
    }

    /**
     * Calculer expires_at depuis validity_months du template
     */
    public function calculateExpiresAt()
    {
        if (! $this->started_at) {
            $this->started_at = Carbon::now();
        }

        $startDate = Carbon::parse($this->started_at);
        $validityMonths = $this->subscription?->validity_months ?? 12;
        $this->expires_at = $startDate->copy()->addMonths($validityMonths);
    }

    /**
     * Est-ce que l'abonnement est proche de la fin (< 20% restant)
     */
    public function getIsNearingEndAttribute()
    {
        return $this->usage_percentage >= 80;
    }

    /**
     * Est-ce que l'abonnement arrive à expiration bientôt (moins de 7 jours)
     */
    public function getIsExpiringAttribute()
    {
        if (! $this->expires_at) {
            return false;
        }

        return Carbon::now()->diffInDays($this->expires_at, false) <= 7 && Carbon::now()->diffInDays($this->expires_at, false) >= 0;
    }

    /**
     * Obtenir les noms des élèves partagés
     */
    public function getStudentNamesAttribute()
    {
        return $this->students->map(function ($student) {
            // Gérer le cas où l'élève n'a pas de compte utilisateur
            if ($student->user) {
                return $student->user->name;
            }
            // Utiliser first_name et last_name de la table students si user n'existe pas
            $firstName = $student->first_name ?? '';
            $lastName = $student->last_name ?? '';
            $name = trim($firstName.' '.$lastName);

            return ! empty($name) ? $name : 'Élève sans nom';
        })->filter()->join(', ');
    }

    /**
     * Vérifier et mettre à jour le statut si nécessaire
     * 📦 ARCHIVAGE : Les abonnements pleins (100% utilisés) passent en 'completed'
     * 🔄 RÉOUVERTURE : Si un abonnement completed redevient disponible (après annulation), le réouvrir
     */
    public function checkAndUpdateStatus()
    {
        // Ne pas recalculer ici pour éviter la récursion (recalculé ailleurs avant l'appel)

        $totalAvailable = $this->resolveTotalAvailableLessons();

        if ($totalAvailable <= 0) {
            return $this->status;
        }

        // 🔄 RÉOUVERTURE : Si l'abonnement est completed mais qu'il redevient disponible
        // (par exemple après annulation d'un cours), le remettre en active
        if ($this->status === 'completed' && $this->lessons_used < $totalAvailable) {
            $this->status = 'active';
            $this->saveQuietly();

            \Log::info("🔄 Abonnement {$this->id} réouvert (completed -> active)", [
                'subscription_instance_id' => $this->id,
                'old_status' => 'completed',
                'new_status' => 'active',
                'reason' => 'Abonnement redevient disponible après annulation',
                'lessons_used' => $this->lessons_used,
                'total_available' => $totalAvailable,
                'remaining' => $totalAvailable - $this->lessons_used,
            ]);

            return 'active';
        }

        // 📦 ARCHIVAGE : Si tous les cours sont utilisés, marquer comme completed (archive)
        if ($this->lessons_used >= $totalAvailable) {
            if ($this->status !== 'completed') {
                $oldStatus = $this->status;
                $this->status = 'completed';
                $this->saveQuietly();

                \Log::info("📦 Abonnement {$this->id} archivé automatiquement", [
                    'subscription_instance_id' => $this->id,
                    'old_status' => $oldStatus,
                    'new_status' => 'completed',
                    'reason' => '100% des cours utilisés',
                    'lessons_used' => $this->lessons_used,
                    'total_available' => $totalAvailable,
                ]);
            }

            return 'completed';
        }

        // Si la date d'expiration est dépassée
        if ($this->expires_at && Carbon::now()->isAfter($this->expires_at)) {
            if ($this->status !== 'expired') {
                $this->status = 'expired';
                $this->saveQuietly();
            }

            return 'expired';
        }

        // Si l'abonnement est actif et qu'il reste des cours, s'assurer qu'il est bien en active
        if ($this->status !== 'active' && $this->lessons_used < $totalAvailable) {
            // Ne pas réouvrir automatiquement les abonnements cancelled ou expired
            // Seulement si c'était completed
            if ($this->status === 'completed') {
                $this->status = 'active';
                $this->saveQuietly();
            }
        }

        return $this->status;
    }

    /**
     * Abonnement « expiré » dont la date de fin est à venir (dates repoussées par le club) :
     * il redevient actif s'il lui reste des cours. Ne sauvegarde pas.
     */
    public function reopenIfNotYetExpired(): bool
    {
        if ($this->status !== 'expired' || $this->expires_at === null || Carbon::now()->isAfter($this->expires_at)) {
            return false;
        }

        $totalAvailable = $this->resolveTotalAvailableLessons();
        if ($totalAvailable > 0 && $this->lessons_used >= $totalAvailable) {
            return false;
        }

        $this->status = 'active';

        return true;
    }

    /**
     * Consommer un cours (attacher au abonnement)
     * Le compteur lessons_used sera recalculé automatiquement par l'observer
     *
     * @param  bool  $force  Si true, ignore le plafond de crédits (forçage club).
     */
    public function consumeLesson(Lesson $lesson, bool $force = false)
    {
        // 🚫 Séance libre : invariant, pas une politique de création. Le drapeau doit tenir quel que
        // soit l'appelant (job de création, génération récurrente, réactivation, rattachement
        // rétroactif, recalcul club). `null` — colonne absente — vaut « déduire », par compatibilité.
        if ($lesson->deduct_from_subscription === false) {
            \Log::info("🚫 Cours {$lesson->id} marqué séance libre : aucun rattachement d'abonnement", [
                'lesson_id' => $lesson->id,
                'subscription_instance_id' => $this->id,
            ]);

            return;
        }

        // 🏖️ Jour de congé club : closeDay() a détaché le cours, aucun appelant ne doit le
        // rattacher (le cours devient « orphelin » et serait repris par le recalcul club).
        if (app(\App\Services\ClubClosureDayService::class)->isLessonOnClosureDay($lesson)) {
            \Log::info("🏖️ Cours {$lesson->id} sur un jour de congé club : aucun rattachement d'abonnement", [
                'lesson_id' => $lesson->id,
                'subscription_instance_id' => $this->id,
            ]);

            return;
        }

        // Vérifier que le cours n'est pas déjà attaché à cet abonnement
        if ($this->lessons()->where('lesson_id', $lesson->id)->exists()) {
            // Le cours est déjà attaché, juste recalculer
            $this->recalculateLessonsUsed();

            return;
        }

        $asOf = $lesson->start_time ? Carbon::parse($lesson->start_time) : Carbon::now();
        if (! $force && $this->getRemainingAttachmentSlots($asOf) <= 0) {
            throw new \Exception('Aucun cours restant dans cet abonnement');
        }

        // Vérifier que le cours est bien du bon type
        // Vérifier si on utilise course_type_id ou discipline_id
        $courseTypeIds = [];
        $courseTypes = $this->subscription->courseTypes;

        foreach ($courseTypes as $courseType) {
            // Si c'est un CourseType, utiliser son id directement
            if ($courseType instanceof CourseType) {
                $courseTypeIds[] = $courseType->id;
            }
            // Si c'est une Discipline (ancien système), récupérer les course_types liés
            else {
                $disciplineCourseTypes = CourseType::where('discipline_id', $courseType->id)->pluck('id')->toArray();
                $courseTypeIds = array_merge($courseTypeIds, $disciplineCourseTypes);
            }
        }

        if (! in_array($lesson->course_type_id, $courseTypeIds)) {
            throw new \Exception('Ce cours n\'est pas inclus dans cet abonnement');
        }

        // Vérifier que l'élève fait partie de cet abonnement (intersection participants du cours ∩ bénéficiaires de l'instance)
        $subscriptionStudentIds = $this->students()->pluck('students.id')->map(fn ($id) => (int) $id)->all();
        $lessonParticipantIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge(
                $lesson->student_id ? [(int) $lesson->student_id] : [],
                $lesson->students()->pluck('students.id')->all()
            )
        ))));

        if ($lessonParticipantIds === []) {
            throw new \Exception('Impossible de déterminer l\'élève participant pour ce cours');
        }

        $hasValidStudent = count(array_intersect($lessonParticipantIds, $subscriptionStudentIds)) > 0;

        if (! $hasValidStudent && $subscriptionStudentIds !== []) {
            throw new \Exception('Cet élève ne fait pas partie de cet abonnement');
        }

        // Vérifier que le cours n'est pas annulé
        if ($lesson->status === 'cancelled') {
            throw new \Exception('Un cours annulé ne peut pas être consommé depuis un abonnement');
        }

        // 📅 LOGIQUE : Mettre à jour started_at si c'est le premier cours réellement pris
        // La date de début doit être basée sur le premier cours, pas sur la création de l'abonnement
        // Sauf si le club a saisi des cours déjà pris (base manuelle) : le carnet a commencé avant,
        // sa date de début (souvent corrigée à la main) ne doit pas être écrasée.
        $isFirstLesson = $this->lessons()->count() === 0;
        $hasManualBase = (int) $this->manual_lessons_used > 0 || $this->lessons_used_reset_at !== null;
        if ($isFirstLesson && ! $hasManualBase && $lesson->start_time) {
            $lessonDate = Carbon::parse($lesson->start_time)->startOfDay();
            // Pour le premier cours, toujours mettre à jour started_at avec la date du cours
            // (peu importe si c'est dans le passé ou le futur)
            $oldStartedAt = $this->started_at;
            $this->started_at = $lessonDate;
            \Log::info("📅 Date de début mise à jour pour subscription_instance {$this->id}", [
                'old_started_at' => $oldStartedAt,
                'new_started_at' => $this->started_at,
                'based_on_lesson' => $lesson->id,
                'lesson_date' => $lesson->start_time,
                'is_first_lesson' => true,
            ]);

            // 🔄 Recalculer expires_at à partir de la nouvelle date de début
            $this->calculateExpiresAt();
            \Log::info("🔄 Date d'expiration recalculée pour subscription_instance {$this->id}", [
                'new_expires_at' => $this->expires_at,
                'based_on_started_at' => $this->started_at,
            ]);
        }

        // 🔄 LOGIQUE : Si l'abonnement est completed, le réouvrir avant d'ajouter le cours
        // Cela permet de gérer les cas où un cours est annulé puis un nouveau cours est pris
        if ($this->status === 'completed') {
            $this->status = 'active';
            \Log::info("🔄 Abonnement {$this->id} réouvert (completed -> active)", [
                'subscription_instance_id' => $this->id,
                'reason' => 'Nouveau cours ajouté après clôture',
                'lesson_id' => $lesson->id,
            ]);
        }

        $this->lessons()->attach($lesson->id);
        $this->load('lessons');

        if ($this->est_legacy !== null) {
            $lesson->est_legacy = $this->est_legacy;
            $lesson->saveQuietly();
            \Log::info("🔄 Statut DCL/NDCL propagé de l'abonnement au cours", [
                'lesson_id' => $lesson->id,
                'subscription_instance_id' => $this->id,
                'est_legacy' => $this->est_legacy,
                'status' => $this->est_legacy ? 'NDCL' : 'DCL',
            ]);
        }

        if ($this->isDirty()) {
            $this->saveQuietly();
        }

        $this->recalculateLessonsUsed();
        $this->checkAndUpdateStatus();

        \Log::info("Cours {$lesson->id} consommé depuis l'abonnement {$this->id}", [
            'lesson_id' => $lesson->id,
            'subscription_instance_id' => $this->id,
            'lessons_used_after' => $this->lessons_used,
            'remaining_lessons' => $this->remaining_lessons,
            'is_first_lesson' => $isFirstLesson,
            'started_at' => $this->started_at,
        ]);
    }

    /**
     * Propager le statut DCL/NDCL (est_legacy) aux cours associés
     */
    public function propagateEstLegacyToLessons()
    {
        if ($this->est_legacy === null) {
            return;
        }

        $lessons = $this->lessons()->get();
        $updatedCount = 0;

        foreach ($lessons as $lesson) {
            if ($lesson->est_legacy !== $this->est_legacy) {
                $lesson->est_legacy = $this->est_legacy;
                $lesson->saveQuietly();
                $updatedCount++;
            }
        }

        \Log::info('🔄 Statut DCL/NDCL propagé aux cours associés', [
            'subscription_instance_id' => $this->id,
            'est_legacy' => $this->est_legacy,
            'status' => $this->est_legacy ? 'NDCL' : 'DCL',
            'total_lessons' => $lessons->count(),
            'updated_lessons' => $updatedCount,
        ]);

        return $updatedCount;
    }

    /**
     * Ajouter un élève à cet abonnement
     */
    public function addStudent(Student $student)
    {
        if (! $this->students()->where('student_id', $student->id)->exists()) {
            $this->students()->attach($student->id);
        }
    }

    /**
     * Retirer un élève de cet abonnement
     */
    public function removeStudent(Student $student)
    {
        $this->students()->detach($student->id);
    }

    /**
     * Trouver le bon abonnement actif pour un élève et un type de cours
     * Retourne l'abonnement actif le plus ancien (par date de création) qui a encore des cours disponibles
     *
     * @param  int  $studentId  ID de l'élève
     * @param  int  $courseTypeId  ID du type de cours
     * @param  int|null  $clubId  ID du club (optionnel, pour filtrer)
     * @return SubscriptionInstance|null
     */
    /**
     * Recalcule les instances liées à un cours annulé (pivot ou cancelled_subscription_instance_ids).
     */
    public static function recalculateForCancelledLesson(Lesson $lesson): void
    {
        $instanceIds = collect($lesson->cancelled_subscription_instance_ids ?? [])
            ->merge(
                self::whereHas('lessons', function ($query) use ($lesson) {
                    $query->where('lesson_id', $lesson->id);
                })->pluck('id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter()
            ->values()
            ->all();

        foreach (self::whereIn('id', $instanceIds)->get() as $instance) {
            $instance->recalculateLessonsUsed();
        }
    }

    public static function findActiveSubscriptionForLesson(
        int $studentId,
        int $courseTypeId,
        ?int $clubId = null,
        ?\Carbon\CarbonInterface $asOf = null,
        bool $allowEmptyCredits = false,
        array $excludeInstanceIds = [],
        bool $allowCompletedInstances = false
    ): ?self {
        $explanation = self::explainActiveSubscriptionForLesson(
            $studentId,
            $courseTypeId,
            $clubId,
            $asOf,
            $allowEmptyCredits,
            $excludeInstanceIds,
            $allowCompletedInstances
        );

        if (! ($explanation['has_active'] ?? false)) {
            return null;
        }

        return $explanation['instance'] ?? null;
    }

    /**
     * Explique pourquoi aucun abonnement n'est utilisable pour créer un cours (précheck UI).
     *
     * @return array{has_active: bool, reason: null|string, instance: ?self} reason: no_subscription|wrong_course_type|no_credits
     */
    public static function explainActiveSubscriptionForLesson(
        int $studentId,
        int $courseTypeId,
        ?int $clubId = null,
        ?\Carbon\CarbonInterface $asOf = null,
        bool $allowEmptyCredits = false,
        array $excludeInstanceIds = [],
        bool $allowCompletedInstances = false
    ): array {
        $activeForStudent = self::sortChronologicallyForDate(
            self::queryActiveForStudent($studentId, $clubId, $asOf, $allowCompletedInstances)
                ->when($excludeInstanceIds !== [], fn ($q) => $q->whereNotIn('id', $excludeInstanceIds))
                ->with(['subscription.template.courseTypes'])
                ->orderBy('created_at', 'asc')
                ->get(),
            $asOf
        );

        if ($activeForStudent->isEmpty()) {
            return ['has_active' => false, 'reason' => 'no_subscription', 'instance' => null];
        }

        $matchingType = $activeForStudent->filter(function (self $instance) use ($courseTypeId) {
            $courseTypes = $instance->subscription?->template?->courseTypes;

            return $courseTypes !== null && $courseTypes->contains('id', $courseTypeId);
        });

        if ($matchingType->isEmpty()) {
            return ['has_active' => false, 'reason' => 'wrong_course_type', 'instance' => null];
        }

        foreach ($matchingType as $instance) {
            if ($allowEmptyCredits || $instance->getRemainingAttachmentSlots($asOf) > 0) {
                return ['has_active' => true, 'reason' => null, 'instance' => $instance];
            }
        }

        // Premier abo du bon type (sans crédit) — utile pour l'UI (n° + 0/total)
        return ['has_active' => false, 'reason' => 'no_credits', 'instance' => $matchingType->first()];
    }

    /**
     * Ordre de consommation des carnets : ils se consomment l'un après l'autre.
     * 1. carnets déjà commencés à la date du cours (début ≤ date) avant ceux qui commencent après ;
     * 2. puis le plus ancien début ; 3. puis la plus ancienne création.
     * Sans date de début, un carnet est considéré comme commencé à sa création.
     *
     * @param  \Illuminate\Support\Collection<int, self>  $instances
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function sortChronologicallyForDate(\Illuminate\Support\Collection $instances, ?\Carbon\CarbonInterface $asOf = null): \Illuminate\Support\Collection
    {
        $reference = Carbon::parse($asOf ?? Carbon::now())->endOfDay();

        return $instances
            ->sort(function (self $a, self $b) use ($reference) {
                $startA = $a->started_at ? Carbon::parse($a->started_at) : ($a->created_at ? Carbon::parse($a->created_at) : null);
                $startB = $b->started_at ? Carbon::parse($b->started_at) : ($b->created_at ? Carbon::parse($b->created_at) : null);
                $laterA = $startA !== null && $startA->gt($reference) ? 1 : 0;
                $laterB = $startB !== null && $startB->gt($reference) ? 1 : 0;

                return [$laterA, $startA?->getTimestamp() ?? 0, $a->created_at?->getTimestamp() ?? 0, (int) $a->id]
                    <=> [$laterB, $startB?->getTimestamp() ?? 0, $b->created_at?->getTimestamp() ?? 0, (int) $b->id];
            })
            ->values();
    }

    /**
     * Abonnements actifs de l'élève, optionnellement cloisonnés au club.
     *
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    private static function queryActiveForStudent(
        int $studentId,
        ?int $clubId = null,
        ?\Carbon\CarbonInterface $asOf = null,
        bool $includeCompletedInstances = false
    ) {
        // `status` ne suffit pas : aucune tâche planifiée ne bascule les instances en 'expired'
        // (seule `subscriptions:repair-counters`, manuelle, le fait via checkAndUpdateStatus).
        // Une instance dont expires_at est dépassé reste donc 'active' et resterait utilisable.
        // Validité évaluée à la date du cours, comme le reste de la sélection : un cours encodé
        // rétroactivement reste couvert s'il a eu lieu pendant la validité du carnet.
        $validityReference = Carbon::parse($asOf ?? Carbon::now())->startOfDay();

        $statuses = $includeCompletedInstances ? ['active', 'completed'] : ['active'];

        $query = self::whereIn('status', $statuses)
            ->where(function ($q) use ($validityReference) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $validityReference);
            })
            ->whereHas('students', function ($q) use ($studentId) {
                $q->where('students.id', $studentId);
            });

        if ($clubId !== null) {
            $query->whereHas('subscription', function ($q) use ($clubId) {
                if (Subscription::hasClubIdColumn()) {
                    $q->where('club_id', $clubId);
                } else {
                    $q->whereHas('template', function ($tq) use ($clubId) {
                        $tq->where('club_id', $clubId);
                    });
                }
            });
        }

        return $query;
    }
}
