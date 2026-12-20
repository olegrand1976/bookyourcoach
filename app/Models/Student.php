<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @OA\Schema(
 *     schema="Student",
 *     type="object",
 *     title="Student",
 *     description="Profil étudiant sur la plateforme",
 *     @OA\Property(property="id", type="integer", format="int64", description="Identifiant unique de l'étudiant", example=1),
 *     @OA\Property(property="user_id", type="integer", description="ID de l'utilisateur associé", example=1),
 *     @OA\Property(property="level", type="string", description="Niveau de l'élève", example="débutant"),
 *     @OA\Property(property="goals", type="string", description="Objectifs de l'élève", example="Apprendre les bases du dressage"),
 *     @OA\Property(property="medical_info", type="string", description="Informations médicales", example="Aucune allergie connue"),
 *     @OA\Property(property="emergency_contact", type="string", description="Contact d'urgence", example="Marie Dupont - 06.12.34.56.78"),
 *     @OA\Property(property="created_at", type="string", format="datetime", description="Date de création"),
 *     @OA\Property(property="updated_at", type="string", format="datetime", description="Date de dernière mise à jour")
 * )
 */
class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'club_id',
        'first_name',
        'last_name',
        'date_of_birth',
        'phone',
        'level',
        'goals',
        'medical_info',
        'emergency_contacts',
        'preferred_disciplines',
        'preferred_levels',
        'preferred_formats',
        'location',
        'max_price',
        'max_distance',
        'notifications_enabled',
        'invite_code',
        'invite_code_expires_at',
        'linked_by_user_id',
        'linked_at',
    ];

    /**
     * Le code d'invitation permet de rattacher la fiche à un compte : il ne sort que
     * par GET /club/students/{id}/invite-code, jamais avec la fiche sérialisée.
     */
    protected $hidden = [
        'invite_code',
        'invite_code_expires_at',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'emergency_contacts' => 'array',
        'preferred_disciplines' => 'array',
        'preferred_levels' => 'array',
        'preferred_formats' => 'array',
        'notifications_enabled' => 'boolean',
        'invite_code_expires_at' => 'datetime',
        'linked_at' => 'datetime',
    ];

    protected $appends = ['age', 'name'];

    /**
     * Get the user that owns the student profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Club principal (optionnel, dérivé de club_id).
     */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Get the clubs that the student belongs to
     */
    public function clubs()
    {
        return $this->belongsToMany(Club::class, 'club_students')
                    ->withPivot(['level', 'goals', 'medical_info', 'preferred_disciplines', 'is_active', 'is_blocked', 'subscription_creation_blocked', 'joined_at'])
                    ->withTimestamps();
    }

    /**
     * Get the primary lessons for this student (for backward compatibility).
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /**
     * Get all lessons for this student (many-to-many relationship).
     */
    public function allLessons(): BelongsToMany
    {
        return $this->belongsToMany(Lesson::class, 'lesson_student')
                    ->withPivot(['status', 'price', 'notes'])
                    ->withTimestamps();
    }

    /**
     * Get the subscriptions for this student.
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get the subscription instances for this student (many-to-many).
     */
    public function subscriptionInstances(): BelongsToMany
    {
        return $this->belongsToMany(SubscriptionInstance::class, 'subscription_instance_students', 'student_id', 'subscription_instance_id')
                    ->withTimestamps();
    }

    /**
     * Get the preferences for this student.
     */
    public function preferences(): HasMany
    {
        return $this->hasMany(StudentPreference::class);
    }

    /**
     * Get the preferred disciplines for this student.
     */
    public function preferredDisciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'student_preferences')
                    ->withPivot(['course_type_id', 'is_preferred', 'priority_level'])
                    ->withTimestamps();
    }

    /**
     * Get the preferred course types for this student.
     */
    public function preferredCourseTypes(): BelongsToMany
    {
        return $this->belongsToMany(CourseType::class, 'student_preferences')
                    ->withPivot(['discipline_id', 'is_preferred', 'priority_level'])
                    ->withTimestamps();
    }

    /**
     * Get the disciplines for this student.
     */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'student_disciplines')
                    ->withTimestamps();
    }

    /**
     * Get the medical documents for this student.
     */
    public function medicalDocuments(): HasMany
    {
        return $this->hasMany(StudentMedicalDocument::class);
    }

    /**
     * Get the recurring slots for this student (blocage long terme).
     */
    public function recurringSlots(): HasMany
    {
        return $this->hasMany(RecurringSlot::class);
    }

    /**
     * Get the students linked to this student (where this student is the primary).
     * Relation pour récupérer les étudiants liés (ce compte est le compte principal).
     */
    public function linkedStudents(): BelongsToMany
    {
        return $this->belongsToMany(
            Student::class,
            'student_family_links',
            'primary_student_id',
            'linked_student_id'
        )->withPivot(['relationship_type', 'created_by', 'created_at'])
         ->withTimestamps();
    }

    /**
     * Get the students that have this student as a linked account.
     * Relation inverse (pour récupérer les étudiants qui ont ce compte comme lié).
     */
    public function linkedFromStudents(): BelongsToMany
    {
        return $this->belongsToMany(
            Student::class,
            'student_family_links',
            'linked_student_id',
            'primary_student_id'
        )->withPivot(['relationship_type', 'created_by', 'created_at'])
         ->withTimestamps();
    }

    /**
     * Get all linked students (bidirectional).
     * Méthode helper pour récupérer tous les étudiants liés (bidirectionnel).
     * 
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getAllLinkedStudents()
    {
        $linked = $this->linkedStudents()->with('user')->get();
        $linkedFrom = $this->linkedFromStudents()->with('user')->get();
        return $linked->merge($linkedFrom)->unique('id');
    }

    /**
     * Get the total number of lessons for this student.
     */
    public function getTotalLessonsAttribute(): int
    {
        return $this->allLessons()->count();
    }

    /**
     * Get the total amount spent by this student.
     */
    public function getTotalSpentAttribute(): float
    {
        $total = 0;
        foreach ($this->allLessons as $lesson) {
            $total += $lesson->pivot->price ?? $lesson->price ?? 0;
        }
        return $total;
    }

    /**
     * Get the age of the student based on date of birth.
     */
    public function getAgeAttribute(): ?int
    {
        if (!$this->date_of_birth) {
            return null;
        }
        
        return \Carbon\Carbon::parse($this->date_of_birth)->age;
    }

    /**
     * Get the full name of the student.
     * Combine first_name and last_name, or use user.name if available.
     */
    public function getNameAttribute(): ?string
    {
        // Le nom de la fiche d'abord : un compte partagé (foyer) porte plusieurs élèves,
        // son nom est celui du titulaire, pas de chacun d'eux.
        $parts = array_filter([trim((string) $this->first_name), trim((string) $this->last_name)]);
        if (! empty($parts)) {
            return implode(' ', $parts);
        }

        if ($this->relationLoaded('user') && $this->user && $this->user->name) {
            return $this->user->name;
        }

        return null;
    }
}
