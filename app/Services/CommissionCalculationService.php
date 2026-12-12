<?php

namespace App\Services;

use App\Support\Sql;
use App\Models\ClubClosureDay;
use App\Models\Lesson;
use App\Models\LessonReplacement;
use App\Models\SubscriptionInstance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Service de calcul des commissions enseignants
 *
 * Ce service gère le calcul des commissions pour deux types d'abonnements :
 * - DCL (est_legacy = false) : Déclaré - Modèle standard et pérenne
 * - NDCL (est_legacy = true ou null) : Non Déclaré - Ancien modèle legacy ou cours non flaggés
 *
 * RÈGLE IMPORTANTE : Les cours/abonnements non flaggés (est_legacy = null) sont traités comme NDCL.
 *
 * Les règles de calcul sont différentes pour chaque type et peuvent être facilement
 * modifiées ou supprimées (pour NDCL) sans affecter le reste du code.
 *
 * Lignes cours : lorsqu’un tarif horaire est défini (pivot club_teachers pour le club du
 * cours si > 0, sinon champ teachers.hourly_rate) et que la durée séance est connue,
 * montant paie = heures × tarif horaire ; sinon recours montant cours / prix / prorata avec
 * notification sur la ligne détaillée.
 */
class CommissionCalculationService
{
    /**
     * Version des règles de calcul, enregistrée avec chaque mois validé (instantané) : à changer
     * dès qu'une règle de paie change, pour savoir avec quelles règles un mois a été figé.
     * 2026-12-09 : contrôle de la paie club (A1–A8, docs/CONTROLE_PAIE_CLUB_2026-12-09.md).
     */
    public const CALCULATION_VERSION = '2026-12-09';

    /**
     * Taux de commission pour DCL (Déclaré - standard)
     * 1.00 = 100% de commission (le montant complet)
     */
    private const DCL_COMMISSION_RATE = 1.00;

    /**
     * Taux de commission pour NDCL (Non Déclaré - legacy)
     * 1.00 = 100% de commission (le montant complet)
     *
     * Note : Identique au DCL. Cette méthode peut être supprimée
     *        lorsque tous les abonnements NDCL seront expirés.
     */
    private const NDCL_COMMISSION_RATE = 1.00;

    /**
     * Calculer la commission pour un abonnement DCL (Déclaré - standard)
     *
     * RÈGLE DCL : Commission = montant × taux_dcl
     *
     * @param  float  $montant  Montant de base de l'abonnement
     * @return float Montant de la commission
     */
    private function calculateDclCommission(float $montant): float
    {
        return round($montant * self::DCL_COMMISSION_RATE, 2);
    }

    /**
     * Calculer la commission pour un abonnement NDCL (Non Déclaré - legacy)
     *
     * RÈGLE NDCL : Commission = montant × taux_ndcl
     *
     * Note : Cette méthode peut être supprimée facilement lorsque tous les
     *        abonnements NDCL seront expirés.
     *
     * @param  float  $montant  Montant de base de l'abonnement
     * @return float Montant de la commission
     */
    private function calculateNdclCommission(float $montant): float
    {
        return round($montant * self::NDCL_COMMISSION_RATE, 2);
    }

    /**
     * Calculer la commission pour un abonnement selon son type
     *
     * @param  SubscriptionInstance  $subscriptionInstance  Instance d'abonnement
     * @return float Montant de la commission calculée
     *
     * @throws \InvalidArgumentException Si le montant est manquant ou invalide
     */
    public function calculateCommission(SubscriptionInstance $subscriptionInstance): float
    {
        // Vérifier que le montant est disponible
        if (! $subscriptionInstance->montant || $subscriptionInstance->montant <= 0) {
            throw new \InvalidArgumentException(
                "Le montant de l'abonnement {$subscriptionInstance->id} est manquant ou invalide."
            );
        }

        $montant = (float) $subscriptionInstance->montant;

        // Appliquer la règle selon le type d'abonnement
        // RÈGLE : est_legacy === false → DCL, sinon (true ou null) → NDCL
        if ($subscriptionInstance->est_legacy === false) {
            // DCL (Déclaré - Standard)
            return $this->calculateDclCommission($montant);
        } else {
            // NDCL (Non Déclaré - Legacy) ou non flaggé (null)
            return $this->calculateNdclCommission($montant);
        }
    }

    /**
     * Générer un rapport de paie pour une période donnée
     *
     * Inclut :
     * - Les paiements d'abonnement sans cours déjà reliés dans la période (SubscriptionInstance avec
     *   date_paiement dans le mois, sans ligne subscription_lessons) — ex. paiement avant consommation
     * - Tous les cours (Lesson) retenus dans le mois : hors abonnement et cours issus d'un abonnement,
     *   attribués à l'enseignant du cours (montant ou price, sinon prorata du montant du carnet payé).
     *
     * @param  int  $year  Année (ex: 2025)
     * @param  int  $month  Mois (1-12)
     * @param  int|null  $clubId  ID du club pour filtrer (optionnel, null = tous les clubs)
     * @return array Rapport structuré par enseignant avec DCL/NDCL
     */
    public function generatePayrollReport(int $year, int $month, ?int $clubId = null): array
    {
        return $this->computePayrollReport($year, $month, $clubId, false)['report'];
    }

    /**
     * Rapport agrégé + lignes détaillées pour export PDF / audit (jour, durée si connue, base, montant).
     *
     * @return array{report: array, lines_by_teacher: array<int, array<int, array<string, mixed>>>}
     */
    public function generatePayrollReportWithLines(int $year, int $month, ?int $clubId = null, ?int $onlyTeacherId = null): array
    {
        return $this->computePayrollReport($year, $month, $clubId, true, $onlyTeacherId);
    }

    /**
     * Cours retenus pour la paie d'une période (source unique : rapport, modale paiements, report).
     *
     * - statut confirmé ou terminé, enseignant renseigné ;
     * - date_paiement dans la période, ou date_paiement vide et début du cours dans la période ;
     * - cours marqués « [NON PAYÉ] » exclus sauf si $includeMarkedUnpaid (la modale les liste).
     *
     * Aucun filtre sur le prix : la paie se calcule au tarif horaire quand il existe, et les cours
     * sans base de calcul sont écartés ensuite (montant nul). Les congés club se filtrent après coup
     * ({@see excludeLessonsOnClubClosureDays()}).
     */
    public function payrollLessonsQuery(Carbon $startDate, Carbon $endDate, ?int $clubId, bool $includeMarkedUnpaid = false): Builder
    {
        $query = Lesson::query()
            ->whereNotNull('teacher_id')
            ->whereIn('status', ['confirmed', 'completed'])
            ->where(function ($query) use ($startDate, $endDate) {
                $query->where(function ($q) use ($startDate, $endDate) {
                    $q->whereNotNull('date_paiement')
                        ->whereBetween('date_paiement', [$startDate, $endDate]);
                })->orWhere(function ($q) use ($startDate, $endDate) {
                    $q->whereNull('date_paiement')
                        ->whereBetween('start_time', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()]);
                });
            });

        if (! $includeMarkedUnpaid) {
            $query->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhereNotLike('notes', '%[NON PAYÉ]%');
            });
        }

        if ($clubId !== null) {
            $query->where('club_id', $clubId);
        }

        return $query;
    }

    /**
     * Montant de paie d'un cours, avec sa base de calcul et son segment (même règle que le rapport).
     *
     * @return array{amount: float, basis: string, basis_label: string, notification: ?string, segment: string, duree_minutes: ?int}
     */
    public function lessonPayrollBreakdown(Lesson $lesson): array
    {
        $payroll = $this->resolveLessonPayrollAmountWithBasis($lesson);

        return $payroll + [
            'segment' => $this->lessonCountsAsDcl($lesson) ? 'DCL' : 'NDCL',
            'duree_minutes' => $this->lessonScheduledDurationMinutes($lesson),
        ];
    }

    /**
     * Paiements d'abonnement du mois que la paie ignore faute d'enseignant : aucun cours relié et
     * pas de teacher_id sur l'abonnement (mêmes filtres que la partie 1 du rapport). Lecture seule :
     * rien n'est attribué automatiquement, le club choisit lui-même l'enseignant (décision du 09/12/2026).
     *
     * @return array<int, array{subscription_instance_id: int, subscription_number: ?string, formule: string, students: string, date_paiement: ?string, montant: float}>
     */
    public function unassignedSubscriptionPayments(int $year, int $month, ?int $clubId): array
    {
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = Carbon::create($year, $month, 1)->endOfMonth();

        $query = SubscriptionInstance::query()
            ->whereBetween('date_paiement', [$startDate, $endDate])
            ->whereNotNull('montant')
            ->where('montant', '>', 0)
            ->whereIn('status', ['active', 'completed'])
            ->whereNull('teacher_id')
            ->whereDoesntHave('lessons')
            ->with(['subscription.template', 'students.user'])
            ->orderBy('date_paiement')
            ->orderBy('id');

        if ($clubId !== null) {
            $query->whereHas('subscription', fn ($q) => $q->where('club_id', $clubId));
        }

        return $query->get()->map(function (SubscriptionInstance $instance) {
            $subscription = $instance->subscription;
            $number = $subscription?->subscription_number;
            $model = $subscription?->template?->model_number;
            $formule = trim(($number ? 'Abonnement '.$number : 'Abonnement').($model ? ' · modèle '.$model : ''));
            $students = $instance->students
                ->map(fn ($student) => $this->formatPayrollSingleStudentDisplayName($student))
                ->filter()
                ->unique()
                ->values()
                ->all();

            return [
                'subscription_instance_id' => (int) $instance->id,
                'subscription_number' => $number,
                'formule' => $formule,
                'students' => $students !== [] ? implode(', ', $students) : '(Aucun élève)',
                'date_paiement' => $instance->date_paiement ? Carbon::parse($instance->date_paiement)->format('Y-m-d') : null,
                'montant' => round((float) $instance->montant, 2),
            ];
        })->values()->all();
    }

    /**
     * Cours donnés dans le mois (début du cours dans le mois) mais réglés plus tard (date_paiement
     * postérieure au mois, action « reporter ») : montant de paie calculé comme dans le rapport.
     * Ces cours sont déjà absents du « total à payer » du mois.
     */
    public function computeDeferredLessonsAmount(int $year, int $month, ?int $clubId = null): float
    {
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = Carbon::create($year, $month, 1)->endOfMonth();

        $query = Lesson::query()
            ->whereNotNull('teacher_id')
            ->whereIn('status', ['confirmed', 'completed'])
            ->whereBetween('start_time', [$startDate, $endDate])
            ->whereNotNull('date_paiement')
            ->where('date_paiement', '>', $endDate)
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhereNotLike('notes', '%[NON PAYÉ]%');
            })
            ->with(['teacher.clubs', 'courseType', 'subscriptionInstances.subscription.template']);

        if ($clubId !== null) {
            $query->where('club_id', $clubId);
        }

        $lessons = $this->filterOutLessonsOnClubClosureDays($query->get(), $startDate, $endDate, $clubId);

        $total = 0.0;
        foreach ($lessons as $lesson) {
            $amount = $this->resolveLessonPayrollAmountWithBasis($lesson)['amount'];
            if ($amount > 0) {
                $total += $amount;
            }
        }

        return round($total, 2);
    }

    /**
     * @return array{report: array, lines_by_teacher: array<int, array<int, array<string, mixed>>>}
     */
    private function computePayrollReport(int $year, int $month, ?int $clubId, bool $includeLines = true, ?int $onlyTeacherId = null): array
    {
        // Définir la période de recherche
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = Carbon::create($year, $month, 1)->endOfMonth();

        // Structure de données pour agréger les résultats par enseignant
        $report = [];
        $linesByTeacher = [];
        /** Minutes de séances (début→fin), hors attente entre cours. */
        $lessonMinutesByTeacher = [];
        /** Minutes d’attente rémunérée entre deux cours (même jour). */
        $waitingMinutesByTeacher = [];

        // ===== PARTIE 1 : ABONNEMENTS =====
        // Collecter tous les abonnements payés durant la période
        $subscriptionQuery = SubscriptionInstance::whereBetween('date_paiement', [$startDate, $endDate])
            ->whereNotNull('montant')
            ->where('montant', '>', 0)
            ->whereIn('status', ['active', 'completed'])
            ->with(['teacher.user', 'subscription']);

        // Filtrer par club si spécifié
        if ($clubId !== null) {
            $subscriptionQuery->whereHas('subscription', function ($q) use ($clubId) {
                $q->where('club_id', $clubId);
            });
        }

        // Une fois au moins un cours consommé (pivot subscription_lessons), tout le montant passe par
        // les lignes cours ; sinon une double compta apparaît (paiement + séances au prorata).
        $subscriptionQuery->whereDoesntHave('lessons');

        // Un seul enseignant (modale paiements) : sans cours relié, l'enseignant est teacher_id.
        if ($onlyTeacherId !== null) {
            $subscriptionQuery->where('teacher_id', $onlyTeacherId);
        }

        $subscriptionInstances = $subscriptionQuery->get();

        // Boucle & Ventilation : Itérer sur chaque abonnement
        foreach ($subscriptionInstances as $instance) {
            // Déterminer l'enseignant (priorité : teacher_id direct, sinon via les cours)
            $teacherId = $this->determineTeacherId($instance);

            if (! $teacherId) {
                \Log::warning("Abonnement {$instance->id} sans enseignant assigné, ignoré dans le rapport de paie");

                continue;
            }

            // Initialiser l'entrée pour cet enseignant si nécessaire
            $this->initializeTeacherEntry($report, $teacherId);

            // Calculer la commission selon le type
            try {
                $commission = $this->calculateCommission($instance);

                // Ajouter au bon "panier" selon le type (DCL ou NDCL)
                // RÈGLE : est_legacy === false → DCL, sinon (true ou null) → NDCL
                if ($instance->est_legacy === false) {
                    $report[$teacherId]['total_commissions_dcl'] += $commission;
                } else {
                    $report[$teacherId]['total_commissions_ndcl'] += $commission;
                }

                // Arrondir les totaux
                $report[$teacherId]['total_commissions_dcl'] = round(
                    $report[$teacherId]['total_commissions_dcl'],
                    2
                );
                $report[$teacherId]['total_commissions_ndcl'] = round(
                    $report[$teacherId]['total_commissions_ndcl'],
                    2
                );

                if ($includeLines) {
                    $paymentDate = $instance->date_paiement ? Carbon::parse($instance->date_paiement) : null;
                    $segment = $instance->est_legacy === false ? 'DCL' : 'NDCL';
                    $templateName = $instance->subscription?->name ?? 'Abonnement';
                    if (! isset($linesByTeacher[$teacherId])) {
                        $linesByTeacher[$teacherId] = [];
                    }
                    $linesByTeacher[$teacherId][] = [
                        'kind' => 'subscription_prepayment',
                        'line_type_label' => 'Prépaiement carnet',
                        'sort_date' => $paymentDate ? $paymentDate->format('Y-m-d') : '0000-00-00',
                        'sort_time' => '00:00:00',
                        'date_display' => $paymentDate ? $paymentDate->format('d/m/Y') : '—',
                        'datetime_display' => $paymentDate ? $paymentDate->format('d/m/Y') : '—',
                        'duree_minutes' => null,
                        'hours' => null,
                        'hours_display' => '—',
                        'segment' => $segment,
                        'label' => 'Paiement abonnement (sans séance liée) — '.$templateName,
                        'reference' => 'SI-'.$instance->id,
                        'basis' => 'paiement_carnet',
                        'basis_label' => 'Montant paiement carnet',
                        'student_display' => null,
                        'amount' => round($commission, 2),
                        'notification' => 'Pas de séance : ligne au montant encaissé (tarif horaire hors périmètre).',
                    ];
                }
            } catch (\InvalidArgumentException $e) {
                \Log::error("Erreur lors du calcul de commission pour l'abonnement {$instance->id}: ".$e->getMessage());

                continue;
            }
        }

        // ===== PARTIE 2 : COURS (tous les cours retenus, y compris consommés sur un carnet abonnement) =====
        // Utiliser montant OU price, ou à défaut valeur au prorata du montant de l’instance payée /
        // nombre de séances du carnet pour les lignes reliées à un abonnement.
        // RÈGLE :
        // - Si date_paiement est définie et dans la période : cours déjà payé dans cette période
        // - Si date_paiement est null et start_time dans la période : cours à payer dans cette période
        // Note : date_paiement sert à marquer un cours comme payé (étape future du développement)
        $lessonQuery = $this->payrollLessonsQuery($startDate, $endDate, $clubId, false)
            ->when($onlyTeacherId !== null, fn ($q) => $q->where('teacher_id', $onlyTeacherId))
            ->with(array_merge([
                'teacher.user',
                'teacher.clubs',
                'club',
                'courseType',
                'subscriptionInstances.subscription.template',
            ], $includeLines ? ['student.user', 'students.user'] : []));

        $lessons = $this->filterOutLessonsOnClubClosureDays(
            $lessonQuery->get(),
            $startDate,
            $endDate,
            $clubId
        );

        // Remplacements acceptés : enseignant d'origine affiché sur la ligne du remplaçant (rapport de prestation).
        $replacedTeacherByLesson = $includeLines ? $this->acceptedReplacementOriginalTeacherNames($lessons) : [];

        // Boucle sur chaque cours retenu
        foreach ($lessons as $lesson) {
            $teacherId = $lesson->teacher_id;

            if (! $teacherId) {
                \Log::warning("Cours {$lesson->id} sans enseignant assigné, ignoré dans le rapport de paie");

                continue;
            }

            // Calculer la commission selon le type (DCL ou NDCL)
            try {
                $payroll = $this->resolveLessonPayrollAmountWithBasis($lesson);
                $amount = $payroll['amount'];
                $basis = $payroll['basis'];
                $basisLabel = $payroll['basis_label'];
                $notification = $payroll['notification'];

                if ($amount <= 0) {
                    \Log::warning("Cours {$lesson->id} sans base de commission (montant, price ou prorata abonnement), ignoré");

                    continue;
                }

                // Entrée enseignant créée seulement pour un cours réellement payé
                $this->initializeTeacherEntry($report, $teacherId);

                $commission = $amount;
                // RÈGLE : est_legacy sur le cours prioritaire pour les lignes cours ; sinon hériter de l’instance d’abonnement
                // est_legacy === false → DCL, sinon (true ou null) → NDCL
                if ($this->lessonCountsAsDcl($lesson)) {
                    $report[$teacherId]['total_commissions_dcl'] += $commission * self::DCL_COMMISSION_RATE;
                } else {
                    $report[$teacherId]['total_commissions_ndcl'] += $commission * self::NDCL_COMMISSION_RATE;
                }

                // Arrondir les totaux
                $report[$teacherId]['total_commissions_dcl'] = round(
                    $report[$teacherId]['total_commissions_dcl'],
                    2
                );
                $report[$teacherId]['total_commissions_ndcl'] = round(
                    $report[$teacherId]['total_commissions_ndcl'],
                    2
                );

                $durationMinutes = $this->lessonScheduledDurationMinutes($lesson);
                if ($durationMinutes !== null && $durationMinutes > 0) {
                    $lessonMinutesByTeacher[$teacherId] = ($lessonMinutesByTeacher[$teacherId] ?? 0) + $durationMinutes;
                }

                $segment = $this->lessonCountsAsDcl($lesson) ? 'DCL' : 'NDCL';
                if ($includeLines) {
                    $studentDisplay = $this->formatPayrollLessonStudentsLabel($lesson);
                    $labelParts = ['Cours #'.$lesson->id];
                    if ($lesson->club?->name) {
                        $labelParts[] = $lesson->club->name;
                    }
                    if ($lesson->courseType?->name) {
                        $labelParts[] = $lesson->courseType->name;
                    }
                    if ($studentDisplay !== null) {
                        $labelParts[] = 'Élève : '.$studentDisplay;
                    }
                    if (! isset($linesByTeacher[$teacherId])) {
                        $linesByTeacher[$teacherId] = [];
                    }
                    $start = $lesson->start_time;
                    $vhLine = $durationMinutes !== null ? $durationMinutes / 60.0 : null;
                    $linesByTeacher[$teacherId][] = [
                        'kind' => 'lesson',
                        'line_type_label' => 'Cours',
                        'sort_date' => $start ? $start->format('Y-m-d') : '0000-00-00',
                        'sort_time' => $start ? $start->format('H:i:s') : '00:00:00',
                        'date_display' => $start ? $start->format('d/m/Y') : '—',
                        'datetime_display' => $start ? $start->format('d/m/Y H:i') : '—',
                        'duree_minutes' => $durationMinutes,
                        'hours' => $vhLine,
                        'hours_display' => $this->formatLessonDurationLineDisplay($durationMinutes),
                        'segment' => $segment,
                        'label' => implode(' — ', $labelParts),
                        'reference' => 'L-'.$lesson->id,
                        'basis' => $basis,
                        'basis_label' => $basisLabel,
                        'student_display' => $studentDisplay,
                        'amount' => round($commission, 2),
                        'notification' => $notification,
                        // Champs descriptifs du rapport de prestation (aucun effet sur les montants).
                        'lesson_id' => (int) $lesson->id,
                        'start_time' => $start ? $start->format('H:i') : null,
                        'end_time' => $lesson->end_time ? $lesson->end_time->format('H:i') : null,
                        'course_type' => $lesson->courseType?->name,
                        'hourly_rate' => $basis === 'hourly_profile' ? $this->resolveEffectiveHourlyRateForLesson($lesson) : null,
                        'replaced_teacher_name' => $replacedTeacherByLesson[(int) $lesson->id] ?? null,
                    ];
                }
            } catch (\Exception $e) {
                \Log::error("Erreur lors du calcul de commission pour le cours {$lesson->id}: ".$e->getMessage());

                continue;
            }
        }

        $this->applyInterLessonGapCompensation(
            $lessons,
            $report,
            $waitingMinutesByTeacher,
            $linesByTeacher,
            $includeLines
        );

        // VH cours = somme minutes séances uniquement (hors attente entre cours).
        foreach ($lessonMinutesByTeacher as $tid => $lessonMin) {
            if (! isset($report[$tid])) {
                continue;
            }
            $report[$tid]['total_duree_cours_minutes'] = (int) $lessonMin;
            $report[$tid]['total_heures_cours'] = $lessonMin > 0 ? round($lessonMin / 60, 2) : 0.0;
        }

        foreach ($waitingMinutesByTeacher as $tid => $waitMin) {
            if (! isset($report[$tid])) {
                continue;
            }
            $report[$tid]['total_duree_attente_minutes'] = (int) $waitMin;
            $report[$tid]['total_duree_attente_display'] = self::formatTotalMinutesAsFrenchHourLabel((int) $waitMin);
        }

        // Calculer le total à payer pour chaque enseignant
        foreach ($report as $teacherId => &$data) {
            $data['total_a_payer'] = round(
                $data['total_commissions_dcl'] + $data['total_commissions_ndcl'],
                2
            );
            $data['total_heures_cours'] = round($data['total_heures_cours'] ?? 0.0, 2);
            $data['total_duree_cours_minutes'] = (int) ($data['total_duree_cours_minutes'] ?? 0);
            $data['total_duree_attente_minutes'] = (int) ($data['total_duree_attente_minutes'] ?? 0);
            $data['total_duree_attente_display'] = self::formatTotalMinutesAsFrenchHourLabel(
                (int) ($data['total_duree_attente_minutes'] ?? 0)
            );
        }
        unset($data);

        if ($includeLines) {
            foreach ($linesByTeacher as $tid => $rows) {
                usort($linesByTeacher[$tid], function (array $a, array $b): int {
                    $c = strcmp($a['sort_date'], $b['sort_date']);
                    if ($c !== 0) {
                        return $c;
                    }

                    return strcmp($a['sort_time'], $b['sort_time']);
                });
            }
        }

        return [
            'report' => $report,
            'lines_by_teacher' => $linesByTeacher,
        ];
    }

    /**
     * Initialiser l'entrée pour un enseignant dans le rapport
     *
     * @param  array  $report  Référence au tableau de rapport
     * @param  int  $teacherId  ID de l'enseignant
     */
    private function initializeTeacherEntry(array &$report, int $teacherId): void
    {
        if (! isset($report[$teacherId])) {
            $teacher = \App\Models\Teacher::with('user')->find($teacherId);
            $report[$teacherId] = [
                'enseignant_id' => $teacherId,
                'nom_enseignant' => $teacher && $teacher->user
                    ? trim(($teacher->user->first_name ?? '').' '.($teacher->user->last_name ?? ''))
                    : "Enseignant #{$teacherId}",
                'total_commissions_dcl' => 0.00,   // DCL = Déclaré (Type 1)
                'total_commissions_ndcl' => 0.00,  // NDCL = Non Déclaré (Type 2)
                'total_a_payer' => 0.00,
                // Sum of lesson durations (start→end); excludes prepayment carnet and inter-lesson waiting.
                'total_heures_cours' => 0.00,
                'total_duree_cours_minutes' => 0,
                'total_duree_attente_minutes' => 0,
                'total_duree_attente_display' => '0 h',
            ];
        }
    }

    /**
     * Déterminer l'ID de l'enseignant pour un abonnement
     *
     * Priorité :
     * 1. teacher_id direct sur l'abonnement
     * 2. Enseignant du premier cours lié à l'abonnement
     *
     * @param  SubscriptionInstance  $instance  Instance d'abonnement
     * @return int|null ID de l'enseignant ou null si aucun trouvé
     */
    private function determineTeacherId(SubscriptionInstance $instance): ?int
    {
        // Priorité 1 : teacher_id direct sur l'abonnement
        if ($instance->teacher_id) {
            return $instance->teacher_id;
        }

        // Priorité 2 : Enseignant du premier cours lié
        $firstLesson = $instance->lessons()
            ->whereNotNull('teacher_id')
            ->orderBy('start_time', 'asc')
            ->first();

        return $firstLesson ? $firstLesson->teacher_id : null;
    }

    /**
     * Base monétaire pour une ligne cours (montant, prix catalogue, ou valeur au prorata du carnet abonnement).
     *
     * @return array{amount: float, basis: string}
     */
    private function resolveLessonCommissionBaseAmountWithBasis(Lesson $lesson): array
    {
        if ($lesson->montant !== null && (float) $lesson->montant > 0.0) {
            return ['amount' => round((float) $lesson->montant, 2), 'basis' => 'montant'];
        }

        if ($lesson->price !== null && (float) $lesson->price > 0.0) {
            return ['amount' => round((float) $lesson->price, 2), 'basis' => 'price'];
        }

        if (! $lesson->relationLoaded('subscriptionInstances')) {
            $lesson->load('subscriptionInstances.subscription.template');
        }

        foreach ($lesson->subscriptionInstances as $instance) {
            $prorated = $this->calculateSubscriptionLessonProRataAmount($instance);
            if ($prorated > 0.0) {
                return ['amount' => $prorated, 'basis' => 'prorata_abonnement'];
            }
        }

        return ['amount' => 0.0, 'basis' => 'none'];
    }

    /**
     * Base monétaire pour une ligne cours (compatibilité).
     */
    private function resolveLessonCommissionBaseAmount(Lesson $lesson): float
    {
        return $this->resolveLessonCommissionBaseAmountWithBasis($lesson)['amount'];
    }

    /**
     * Durée prévue séance en minutes discrètes (début → fin), aucun arrondi intermédiaire.
     * Le VH agrégé est toujours (somme minutes) / 60 pour éviter le biais × séances courtes (ex. 20 min).
     */
    private function lessonScheduledDurationMinutes(Lesson $lesson): ?int
    {
        if (! $lesson->start_time || ! $lesson->end_time) {
            return null;
        }

        $minutes = (int) $lesson->start_time->diffInMinutes($lesson->end_time);

        return $minutes > 0 ? $minutes : null;
    }

    /**
     * Période strictement postérieure au mois civil en cours (fuseau club / app).
     */
    public static function isPayrollPeriodInFuture(int $year, int $month, ?string $timezone = null): bool
    {
        $tz = $timezone ?? (string) config(
            'bookyourcoach.club_daily_planning_insight.timezone',
            config('app.timezone')
        );
        $now = Carbon::now($tz);
        $currentYear = (int) $now->year;
        $currentMonth = (int) $now->month;

        return $year > $currentYear || ($year === $currentYear && $month > $currentMonth);
    }

    /**
     * Seul un mois terminé peut être validé (figé) : le mois civil en cours est provisoire
     * (il compte les cours confirmés à venir), les mois futurs sont refusés.
     */
    public static function isPayrollPeriodValidatable(int $year, int $month, ?string $timezone = null): bool
    {
        if (self::isPayrollPeriodInFuture($year, $month, $timezone)) {
            return false;
        }

        $tz = $timezone ?? (string) config(
            'bookyourcoach.club_daily_planning_insight.timezone',
            config('app.timezone')
        );
        $now = Carbon::now($tz);

        return ! ($year === (int) $now->year && $month === (int) $now->month);
    }

    /**
     * Affichage lisible des durées cumulées (ex. 160 min → « 2h40min », pas « 2,67 h »).
     */
    public static function formatTotalMinutesAsFrenchHourLabel(int $totalMinutes): string
    {
        if ($totalMinutes <= 0) {
            return '0 h';
        }
        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;
        if ($m === 0) {
            return sprintf('%dh', $h);
        }

        return sprintf('%dh%dmin', $h, $m);
    }

    private function formatLessonDurationLineDisplay(?int $minutes): string
    {
        if ($minutes === null || $minutes <= 0) {
            return '—';
        }

        return sprintf(
            '%d min (%s)',
            $minutes,
            self::formatTotalMinutesAsFrenchHourLabel($minutes)
        );
    }

    /**
     * Cours confirmés un jour de fermeture / congés club : exclus de la paie (les séances ne sont pas réalisées).
     *
     * @param  Collection<int, Lesson>  $lessons
     * @return Collection<int, Lesson>
     */
    private function filterOutLessonsOnClubClosureDays(Collection $lessons, Carbon $startDate, Carbon $endDate, ?int $clubId): Collection
    {
        // Les fermetures se lisent sur les dates des cours eux-mêmes, pas sur le mois du rapport :
        // un cours reporté (date_paiement) peut appartenir à un autre mois (contrôle paie A4).
        $days = $lessons
            ->map(fn (Lesson $lesson) => $lesson->start_time ? LessonCalendarDate::toYmd($lesson->start_time) : null)
            ->filter()
            ->values();
        if ($days->isEmpty()) {
            return $lessons->values();
        }

        $query = ClubClosureDay::query()
            ->whereDate('closed_on', '>=', $days->min())
            ->whereDate('closed_on', '<=', $days->max());
        if ($clubId !== null) {
            $query->where('club_id', $clubId);
        } else {
            $query->whereIn('club_id', $lessons->pluck('club_id')->filter()->unique()->values()->all());
        }
        $closedKeys = [];
        foreach ($query->get(['club_id', 'closed_on']) as $row) {
            $closedKeys[$row->club_id.'|'.$row->closed_on->format('Y-m-d')] = true;
        }

        return $lessons->filter(function (Lesson $lesson) use ($closedKeys) {
            if (! $lesson->club_id || ! $lesson->start_time) {
                return true;
            }
            $ymd = LessonCalendarDate::toYmd($lesson->start_time);

            return $ymd !== null && empty($closedKeys[$lesson->club_id.'|'.$ymd]);
        })->values();
    }

    /**
     * Exclut les cours d’un jour de fermeture club (congés) — réutilisable hors rapport agrégé.
     *
     * @param  Collection<int, Lesson>  $lessons
     * @return Collection<int, Lesson>
     */
    public function excludeLessonsOnClubClosureDays(
        Collection $lessons,
        Carbon $startDate,
        Carbon $endDate,
        ?int $clubId = null
    ): Collection {
        return $this->filterOutLessonsOnClubClosureDays($lessons, $startDate, $endDate, $clubId);
    }

    /**
     * Fin de séance pour calcul d’écart (end_time ou durée type de cours).
     */
    private function lessonEndTimeForGapCompensation(Lesson $lesson): ?Carbon
    {
        if ($lesson->end_time) {
            return Carbon::parse($lesson->end_time);
        }
        $lesson->loadMissing('courseType');
        if (! $lesson->start_time) {
            return null;
        }
        $start = Carbon::parse($lesson->start_time);
        $dur = (int) ($lesson->courseType?->duration_minutes ?? 0);
        if ($dur <= 0) {
            $dur = 60;
        }

        return $start->copy()->addMinutes($dur);
    }

    /**
     * €/h pour temps d’attente entre deux cours : tarif horaire effectif du cours suivant, ou dérivé montant/durée.
     */
    private function resolveGapHourlyRateFromNextLesson(Lesson $next): ?float
    {
        $hourly = $this->resolveEffectiveHourlyRateForLesson($next);
        if ($hourly !== null && $hourly > 0) {
            return $hourly;
        }
        $pay = $this->resolveLessonPayrollAmountWithBasis($next);
        $min = $this->lessonScheduledDurationMinutes($next);
        if ($pay['amount'] > 0 && $min !== null && $min > 0) {
            return round(($pay['amount'] / $min) * 60.0, 4);
        }

        return null;
    }

    /**
     * Rémunérer l’intervalle entre la fin d’un cours et le début du suivant (même jour, même enseignant),
     * au tarif horaire (ou équivalent) du cours suivant.
     *
     * @param  Collection<int, Lesson>  $lessons
     * @param  array<int, int>  $waitingMinutesByTeacher
     * @param  array<int, array<int, array<string, mixed>>>  $linesByTeacher
     */
    private function applyInterLessonGapCompensation(
        Collection $lessons,
        array &$report,
        array &$waitingMinutesByTeacher,
        array &$linesByTeacher,
        bool $appendDetailLines
    ): void {
        $byTeacherDay = [];
        foreach ($lessons as $lesson) {
            if (! $lesson->teacher_id || ! $lesson->start_time) {
                continue;
            }
            $tid = (int) $lesson->teacher_id;
            $day = LessonCalendarDate::toYmd($lesson->start_time);
            if ($day === null) {
                continue;
            }
            $byTeacherDay[$tid][$day][] = $lesson;
        }

        foreach ($byTeacherDay as $tid => $days) {
            foreach ($days as $day => $dayLessons) {
                usort($dayLessons, function (Lesson $a, Lesson $b): int {
                    return $a->start_time <=> $b->start_time;
                });
                $n = count($dayLessons);
                // Fin réelle d'occupation : le cours qui finit le plus tard parmi ceux déjà commencés.
                // Avec deux cours qui se chevauchent, l'attente part de la fin du plus long, pas du
                // dernier commencé (contrôle paie A3).
                $prev = null;
                $prevEnd = null;
                for ($i = 0; $i < $n - 1; $i++) {
                    $current = $dayLessons[$i];
                    $currentEnd = $this->lessonEndTimeForGapCompensation($current);
                    if ($currentEnd && (! $prevEnd || $currentEnd->greaterThan($prevEnd))) {
                        $prevEnd = $currentEnd;
                        $prev = $current;
                    }
                    $next = $dayLessons[$i + 1];
                    $nextStart = $next->start_time ? Carbon::parse($next->start_time) : null;
                    if (! $prev || ! $prevEnd || ! $nextStart) {
                        continue;
                    }
                    $gapSec = $nextStart->getTimestamp() - $prevEnd->getTimestamp();
                    $gapMin = intdiv($gapSec, 60);
                    if ($gapMin <= 0) {
                        continue;
                    }
                    $euroPerHour = $this->resolveGapHourlyRateFromNextLesson($next);
                    if ($euroPerHour === null || $euroPerHour <= 0) {
                        continue;
                    }
                    $amount = round($euroPerHour * ($gapMin / 60.0), 2);
                    if ($amount <= 0) {
                        continue;
                    }

                    $this->initializeTeacherEntry($report, $tid);
                    $segmentDcl = $this->lessonCountsAsDcl($next);
                    if ($segmentDcl) {
                        $report[$tid]['total_commissions_dcl'] = round($report[$tid]['total_commissions_dcl'] + $amount, 2);
                    } else {
                        $report[$tid]['total_commissions_ndcl'] = round($report[$tid]['total_commissions_ndcl'] + $amount, 2);
                    }
                    $report[$tid]['total_a_payer'] = round(
                        $report[$tid]['total_commissions_dcl'] + $report[$tid]['total_commissions_ndcl'],
                        2
                    );

                    $waitingMinutesByTeacher[$tid] = ($waitingMinutesByTeacher[$tid] ?? 0) + $gapMin;

                    if ($appendDetailLines) {
                        $segment = $segmentDcl ? 'DCL' : 'NDCL';
                        $gapStart = $prevEnd->copy();
                        if (! isset($linesByTeacher[$tid])) {
                            $linesByTeacher[$tid] = [];
                        }
                        $linesByTeacher[$tid][] = [
                            'kind' => 'inter_lesson_gap',
                            'line_type_label' => 'En attente (cours suivant)',
                            'sort_date' => $day,
                            'sort_time' => $gapStart->format('H:i:s'),
                            'date_display' => $gapStart->format('d/m/Y'),
                            'datetime_display' => $gapStart->format('d/m/Y H:i').' → '.$nextStart->format('H:i'),
                            'duree_minutes' => $gapMin,
                            'hours' => $gapMin / 60.0,
                            'hours_display' => $this->formatLessonDurationLineDisplay($gapMin),
                            'segment' => $segment,
                            'label' => sprintf(
                                'En attente pour cours suivant au tarif (cours #%d%s)',
                                $next->id,
                                $next->courseType?->name ? ' — '.$next->courseType->name : ''
                            ),
                            'reference' => 'GAP-'.$prev->id.'-'.$next->id,
                            'basis' => 'inter_lesson_gap',
                            'basis_label' => sprintf(
                                'Attente rémunérée entre cours #%d et #%d — tarif horaire du cours #%d',
                                $prev->id,
                                $next->id,
                                $next->id
                            ),
                            'student_display' => null,
                            'amount' => $amount,
                            'notification' => null,
                            'start_time' => $gapStart->format('H:i'),
                            'end_time' => $nextStart->format('H:i'),
                            'hourly_rate' => round($euroPerHour, 2),
                        ];
                    }
                }
            }
        }
    }

    /**
     * Cours repris par remplacement accepté : nom de l'enseignant d'origine, par id de cours.
     * Seuls les remplacements dont le remplaçant donne encore le cours sont retenus.
     *
     * @param  Collection<int, Lesson>  $lessons
     * @return array<int, string>
     */
    private function acceptedReplacementOriginalTeacherNames(Collection $lessons): array
    {
        $teacherByLesson = $lessons->mapWithKeys(fn (Lesson $l) => [(int) $l->id => (int) $l->teacher_id])->all();
        if ($teacherByLesson === []) {
            return [];
        }

        $names = [];
        foreach (array_chunk(array_keys($teacherByLesson), 500) as $ids) {
            LessonReplacement::query()
                ->whereIn('lesson_id', $ids)
                ->where('status', 'accepted')
                ->with('originalTeacher.user')
                ->orderBy('responded_at')
                ->get()
                ->each(function (LessonReplacement $replacement) use ($teacherByLesson, &$names) {
                    $lessonId = (int) $replacement->lesson_id;
                    if ((int) $replacement->replacement_teacher_id !== ($teacherByLesson[$lessonId] ?? 0)) {
                        return;
                    }
                    $user = $replacement->originalTeacher?->user;
                    $name = $user ? trim(($user->first_name ?? '').' '.($user->last_name ?? '')) : '';
                    if ($name === '' && $user) {
                        $name = (string) ($user->name ?? '');
                    }
                    $names[$lessonId] = $name !== '' ? $name : 'Enseignant #'.$replacement->original_teacher_id;
                });
        }

        return $names;
    }

    /**
     * Libellé élève(s) pour lignes paie / PDF / UI (évite N+1 : relations déjà eager-loadées).
     *
     * Important : ne pas exiger relationLoaded('students') — le rapport ne chargeait que student.user,
     * donc les participants uniquement sur lesson_student étaient ignorés et la ligne paie n’affichait pas d’élève.
     */
    private function formatPayrollLessonStudentsLabel(Lesson $lesson): ?string
    {
        $lesson->loadMissing(['student.user', 'students.user']);

        $names = [];
        foreach ($lesson->students as $student) {
            $n = $this->formatPayrollSingleStudentDisplayName($student);
            if ($n !== null && $n !== '') {
                $names[] = $n;
            }
        }
        $names = array_values(array_unique($names));

        if ($names === [] && $lesson->student) {
            $n = $this->formatPayrollSingleStudentDisplayName($lesson->student);
            if ($n !== null && $n !== '') {
                $names[] = $n;
            }
        }

        if ($names === []) {
            return null;
        }

        if (count($names) === 1) {
            return $names[0];
        }

        return $names[0].' +'.(count($names) - 1);
    }

    /**
     * Nom affichable pour la paie : User lié, sinon champs profil Student, sinon accessor name.
     */
    private function formatPayrollSingleStudentDisplayName(\App\Models\Student $student): ?string
    {
        $student->loadMissing('user');
        $user = $student->user;
        if ($user) {
            $n = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
            if ($n === '') {
                $n = $user->name ?? '';
            }
            if ($n !== '') {
                return $n;
            }
        }

        $fromProfile = trim(($student->first_name ?? '').' '.($student->last_name ?? ''));
        if ($fromProfile !== '') {
            return $fromProfile;
        }

        $fromAccessor = $student->name;

        return $fromAccessor !== null && $fromAccessor !== '' ? $fromAccessor : null;
    }

    /**
     * Tarif horaire pour la paie séance : pivot club × enseignant (si défini et > 0), sinon champ profil Teacher.
     */
    private function resolveEffectiveHourlyRateForLesson(Lesson $lesson): ?float
    {
        $lesson->loadMissing(['teacher.clubs']);

        $teacher = $lesson->teacher;
        if (! $teacher) {
            return null;
        }

        return $this->effectiveHourlyRateForTeacherInClub($teacher, $lesson->club_id ? (int) $lesson->club_id : null);
    }

    /**
     * Tarif horaire effectif d'un enseignant dans un club (pivot club_teachers si > 0, sinon profil) : celui de la paie,
     * repris par la proposition de planning de la veille pour chiffrer l'attente entre cours.
     */
    public function effectiveHourlyRateForTeacherInClub(\App\Models\Teacher $teacher, ?int $clubId): ?float
    {
        $teacher->loadMissing('clubs');

        if ($clubId) {
            $clubTeacher = $teacher->clubs->firstWhere('id', $clubId);
            $pivotRate = $clubTeacher?->pivot?->hourly_rate ?? null;
            if ($pivotRate !== null && (float) $pivotRate > 0.0) {
                return round((float) $pivotRate, 2);
            }
        }

        $profileRate = $teacher->hourly_rate ?? null;

        return $profileRate !== null && (float) $profileRate > 0.0 ? round((float) $profileRate, 2) : null;
    }

    /**
     * Montant à payer pour un cours : priorité durée × tarif horaire effectif lorsque disponible.
     *
     * @return array{amount: float, basis: string, basis_label: string, notification: ?string}
     */
    private function resolveLessonPayrollAmountWithBasis(Lesson $lesson): array
    {
        $hourlyRate = $this->resolveEffectiveHourlyRateForLesson($lesson);
        $minutes = $this->lessonScheduledDurationMinutes($lesson);

        if ($hourlyRate !== null && $hourlyRate > 0.0 && $minutes !== null && $minutes > 0) {
            // €/h × (minutes réelles ÷ 60) — pas d’arrondi « durée » avant multiplication
            $amount = round($hourlyRate * ($minutes / 60.0), 2);

            return [
                'amount' => $amount,
                'basis' => 'hourly_profile',
                'basis_label' => sprintf(
                    'Tarif horaire (%.2f €/h × %d min)',
                    $hourlyRate,
                    $minutes,
                ),
                'notification' => null,
            ];
        }

        $fallback = $this->resolveLessonCommissionBaseAmountWithBasis($lesson);
        $notification = null;
        if ($hourlyRate === null || $hourlyRate <= 0.0) {
            $notification = 'Aucun tarif horaire valide (rattachement club puis profil enseignant). Montant / prix cours ou prorata carnet utilisé.';
        } else {
            $notification = 'Tarif horaire enregistré mais durée séance introuvable (vérifiez début/fin du cours sur la réservation). Montant / prix ou prorata utilisé.';
        }

        return [
            'amount' => $fallback['amount'],
            'basis' => $fallback['basis'],
            'basis_label' => match ($fallback['basis']) {
                'montant' => 'Montant saisi sur le cours',
                'price' => 'Prix catalogue',
                'prorata_abonnement' => 'Prorata séance (carnet / nb séances)',
                default => $fallback['basis'],
            },
            'notification' => $notification,
        ];
    }

    /**
     * montant du carnet / nombre de séances payantes (template), minimum 1 pour éviter division par zéro.
     */
    private function calculateSubscriptionLessonProRataAmount(SubscriptionInstance $instance): float
    {
        $packAmount = $instance->montant !== null ? (float) $instance->montant : 0.0;
        if ($packAmount <= 0.0) {
            return 0.0;
        }

        $instance->loadMissing('subscription.template');

        $subscription = $instance->subscription;
        if (! $subscription) {
            return round($packAmount, 2);
        }

        $slots = (int) ($subscription->total_available_lessons ?? 0);
        if ($slots < 1) {
            $slots = 1;
        }

        return round($packAmount / $slots, 2);
    }

    /**
     * DCL si le cours est explicitement déclaré ; sinon hériter du type de l’instance d’abonnement liée.
     */
    private function lessonCountsAsDcl(Lesson $lesson): bool
    {
        if ($lesson->est_legacy === false) {
            return true;
        }
        if ($lesson->est_legacy === true) {
            return false;
        }

        if (! $lesson->relationLoaded('subscriptionInstances')) {
            $lesson->load('subscriptionInstances');
        }

        $instance = $lesson->subscriptionInstances->first();
        if ($instance !== null) {
            return $instance->est_legacy === false;
        }

        return false;
    }

    /**
     * Obtenir les taux de commission (pour affichage/debug)
     *
     * @return array Taux de commission par type (DCL/NDCL)
     */
    public function getCommissionRates(): array
    {
        return [
            'dcl_rate' => self::DCL_COMMISSION_RATE,   // DCL = Déclaré
            'ndcl_rate' => self::NDCL_COMMISSION_RATE, // NDCL = Non Déclaré
        ];
    }

    /**
     * « année, mois » d'une colonne date, compatible MySQL, PostgreSQL et SQLite (tests).
     */
    private function yearMonthSelect(Builder $query, string $column): string
    {
        $connexion = $query->getConnection();

        return Sql::annee($column, $connexion).' as year, '.Sql::mois($column, $connexion).' as month';
    }

    /**
     * Obtenir les périodes disponibles pour les rapports
     *
     * @param  int|null  $clubId  ID du club pour filtrer (optionnel)
     * @return array Liste des périodes avec des données
     */
    public function getAvailableReportPeriods(?int $clubId = null): array
    {
        $periods = [];

        // Chercher dans les abonnements
        $subscriptionQuery = SubscriptionInstance::whereNotNull('date_paiement')
            ->whereNotNull('montant')
            ->where('montant', '>', 0);

        if ($clubId !== null) {
            $subscriptionQuery->whereHas('subscription', function ($q) use ($clubId) {
                $q->where('club_id', $clubId);
            });
        }

        $subscriptionDates = $subscriptionQuery
            ->selectRaw($this->yearMonthSelect($subscriptionQuery, 'date_paiement'))
            ->distinct()
            ->get();

        // Cours : même périmètre que le rapport (cours sur abonnement compris, aucun filtre de prix).
        // Avant le contrôle paie (A5), les mois dont tous les cours étaient sur abonnement manquaient.
        $baseLessonQuery = function ($clubId) {
            $query = Lesson::query()
                ->whereNotNull('teacher_id')
                ->whereIn('status', ['confirmed', 'completed']);

            if ($clubId !== null) {
                $query->where('club_id', $clubId);
            }

            return $query;
        };

        // Récupérer les dates depuis date_paiement
        $withPayment = $baseLessonQuery($clubId)->whereNotNull('date_paiement');
        $lessonDatesWithPayment = $withPayment
            ->selectRaw($this->yearMonthSelect($withPayment, 'date_paiement'))
            ->distinct()
            ->get();

        // Récupérer les dates depuis start_time (pour les cours sans date_paiement)
        $withoutPayment = $baseLessonQuery($clubId)->whereNull('date_paiement');
        $lessonDatesWithoutPayment = $withoutPayment
            ->selectRaw($this->yearMonthSelect($withoutPayment, 'start_time'))
            ->distinct()
            ->get();

        // Combiner les dates de cours (avec et sans date_paiement)
        $lessonDates = $lessonDatesWithPayment->concat($lessonDatesWithoutPayment);

        // Combiner avec les dates d'abonnements et dédupliquer
        $allDates = $subscriptionDates->concat($lessonDates)->unique(function ($item) {
            return $item->year.'-'.$item->month;
        });

        foreach ($allDates as $date) {
            $year = (int) $date->year;
            $month = (int) $date->month;
            if (self::isPayrollPeriodInFuture($year, $month)) {
                continue;
            }
            $periods[] = [
                'year' => $year,
                'month' => $month,
            ];
        }

        // Trier par date décroissante
        usort($periods, function ($a, $b) {
            if ($a['year'] !== $b['year']) {
                return $b['year'] - $a['year'];
            }

            return $b['month'] - $a['month'];
        });

        return $periods;
    }
}
