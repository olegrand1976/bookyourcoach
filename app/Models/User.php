<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Auth\Passwords\CanResetPassword;
use App\Notifications\ResetPasswordNotification;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, CanResetPassword;

    /**
     * Role constants
     */
    public const ROLE_ADMIN = 'admin';
    public const ROLE_TEACHER = 'teacher';
    public const ROLE_STUDENT = 'student';
    public const ROLE_CLUB = 'club';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'email',
        'password',
        'role',
        'phone',
        'birth_date',
        'niss',
        'address',
        'street',
        'street_number',
        'street_box',
        'postal_code',
        'city',
        'country',
        'bank_account_number',
        'experience_start_date',
        'is_active',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    /** Champs sensibles retirés des listes (admin) : NISS et IBAN. */
    public const LIST_HIDDEN_SENSITIVE = ['niss', 'bank_account_number'];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        // Données sensibles : jamais sérialisées par défaut (relations teacher.user,
        // student.user…). Les écrans qui en ont besoin les rendent visibles
        // explicitement : profil du titulaire, admin, fiche enseignant du club.
        'niss',
        'bank_account_number',
    ];

    /**
     * @var array<int, string>
     */
    protected $appends = [
        'two_factor_enabled',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        // birth_date n'est PAS casté en 'date' pour éviter les problèmes de fuseau horaire
        // Il est géré manuellement via setBirthDateAttribute et getBirthDateAttribute
        'experience_start_date' => 'date',
        'is_active' => 'boolean',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
    ];

    /**
     * Set the birth_date attribute.
     * Force the date to be saved as a pure date string (YYYY-MM-DD) without timezone conversion.
     */
    public function setBirthDateAttribute($value)
    {
        if (empty($value) || $value === null) {
            $this->attributes['birth_date'] = null;
            return;
        }

        // Extract just the date part (YYYY-MM-DD) from any format
        $dateString = null;
        
        if ($value instanceof \Carbon\Carbon) {
            $dateString = $value->format('Y-m-d');
        } elseif (is_string($value)) {
            // Extract just the date part (YYYY-MM-DD) from string
            // Handle both "YYYY-MM-DD" and "YYYY-MM-DDTHH:MM:SS..." formats
            if (strpos($value, 'T') !== false) {
                $dateString = substr($value, 0, 10);
            } elseif (strlen($value) >= 10) {
                $dateString = substr($value, 0, 10);
            } else {
                $dateString = $value;
            }
        } else {
            $dateString = $value;
        }

        // Validate the date format
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateString)) {
            // Store directly as string to avoid any Carbon timezone conversion
            // This ensures the date is stored exactly as provided (no day shift)
            $this->attributes['birth_date'] = $dateString;
            
            \Log::info('User::setBirthDateAttribute - Date sauvegardée:', [
                'input' => $value,
                'extracted' => $dateString,
                'stored' => $this->attributes['birth_date']
            ]);
        } else {
            \Log::warning('User::setBirthDateAttribute - Format de date invalide', [
                'value' => $value,
                'extracted' => $dateString
            ]);
            $this->attributes['birth_date'] = $dateString;
        }
    }

    /**
     * Get the birth_date attribute.
     * Return as a pure date string (YYYY-MM-DD) without timezone conversion.
     */
    public function getBirthDateAttribute($value)
    {
        if (empty($value)) {
            return null;
        }

        // If it's already a string, return it directly (may be YYYY-MM-DD or YYYY-MM-DD HH:MM:SS)
        if (is_string($value)) {
            // Extract just the date part (YYYY-MM-DD) if it contains time
            if (strpos($value, ' ') !== false || strpos($value, 'T') !== false) {
                return substr($value, 0, 10);
            }
            // If it's already in YYYY-MM-DD format, return it directly
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return $value;
            }
            // If it's a valid date string but in another format, try to parse it
            try {
                $date = \Carbon\Carbon::parse($value);
                return $date->format('Y-m-d');
            } catch (\Exception $e) {
                // If parsing fails, return the original value
                return $value;
            }
        }

        // If it's a Carbon instance or DateTime, format it as YYYY-MM-DD
        if ($value instanceof \Carbon\Carbon || $value instanceof \DateTime || $value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value;
    }

    /**
     * Get the clubs associated with this user (for club managers).
     */
    public function clubs()
    {
        return $this->belongsToMany(Club::class, 'club_user')
            ->withPivot('role', 'is_admin', 'joined_at')
            ->withTimestamps();
    }

    /**
     * Get the first club associated with this user (helper method).
     */
    public function getFirstClub()
    {
        // Compte double : le club géré, jamais un club où il n'est qu'enseignant.
        if ($this->hasDualProfile()) {
            return $this->managedClubs()->first();
        }

        return $this->clubs()->first();
    }

    /**
     * Get the teacher profile for this user.
     */
    public function teacher()
    {
        return $this->hasOne(Teacher::class);
    }

    /**
     * Get the student profile for this user.
     */
    public function student()
    {
        return $this->hasOne(Student::class);
    }

    /**
     * All student profiles attached to this user (same email / compte parent).
     * hasOne(student) is not sufficient when several rows share the same user_id.
     */
    public function students()
    {
        return $this->hasMany(Student::class);
    }

    /**
     * Get the profile for this user.
     */
    public function profile()
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Envoyer la notification de réinitialisation de mot de passe
     * Surcharge pour utiliser l'URL du frontend au lieu de la route Laravel
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Rôle actif pour cette requête, choisi par un compte double (club + enseignant).
     * Jamais enregistré : users.role garde le rôle principal.
     */
    private ?string $activeRole = null;

    private ?bool $dualProfile = null;

    /**
     * $user->role renvoie le rôle actif s'il y en a un. L'attribut brut n'est pas
     * touché : un save() ne peut pas enregistrer le rôle de la bascule.
     */
    public function getRoleAttribute($value)
    {
        return $this->activeRole ?? $value;
    }

    /** Rôle enregistré en base, indépendant de la bascule. */
    public function primaryRole(): ?string
    {
        return $this->attributes['role'] ?? null;
    }

    /** Rôles club_user qui font d'un compte le gérant d'un club (même liste que Club.php). */
    public const CLUB_MANAGER_ROLES = ['owner', 'manager', 'admin'];

    /**
     * Clubs que ce compte gère, à distinguer d'une simple appartenance comme
     * enseignant ou élève. is_admin seul ne suffit pas : on ne rend pas un
     * enseignant double (et soumis à la 2FA) sur un drapeau hérité.
     */
    public function managedClubs()
    {
        return $this->clubs()->wherePivotIn('role', self::CLUB_MANAGER_ROLES);
    }

    /**
     * Compte qui est à la fois enseignant et gérant de club : il bascule de l'un à
     * l'autre depuis l'en-tête, et la 2FA lui est imposée dans les deux rôles.
     */
    public function hasDualProfile(): bool
    {
        return $this->dualProfile ??= match ($this->primaryRole()) {
            self::ROLE_TEACHER => $this->managedClubs()->exists(),
            self::ROLE_CLUB => $this->teacher()->exists(),
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    public function availableRoles(): array
    {
        return $this->hasDualProfile()
            ? [self::ROLE_CLUB, self::ROLE_TEACHER]
            : array_values(array_filter([$this->primaryRole()]));
    }

    /**
     * Sérialisé seulement à la demande ($user->append('available_roles')), dans les
     * réponses d'authentification : pas de requête en plus pour chaque liste d'utilisateurs.
     *
     * @return list<string>
     */
    public function getAvailableRolesAttribute(): array
    {
        return $this->availableRoles();
    }

    /**
     * Bascule le rôle de cette instance pour la requête en cours. Refusée (false)
     * pour un rôle que le compte ne détient pas.
     */
    public function actAs(string $role): bool
    {
        if (! in_array($role, $this->availableRoles(), true)) {
            return false;
        }

        $this->activeRole = $role === $this->primaryRole() ? null : $role;

        return true;
    }

    /**
     * Check if user has a specific role
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Get or create student profile for this user
     * Returns the student profile, creating it if it doesn't exist
     */
    public function getOrCreateStudent()
    {
        if ($this->role !== 'student') {
            return null;
        }

        if (!$this->student) {
            $this->student = \App\Models\Student::create([
                'user_id' => $this->id,
                'first_name' => $this->first_name,
                'last_name' => $this->last_name,
                'phone' => $this->phone,
            ]);

            // Si l'étudiant a des clubs dans la table pivot, définir le premier comme club principal
            $firstClub = \Illuminate\Support\Facades\DB::table('club_students')
                ->where('student_id', $this->student->id)
                ->where('is_active', true)
                ->orderBy('joined_at', 'asc')
                ->first();

            if ($firstClub && !$this->student->club_id) {
                $this->student->club_id = $firstClub->club_id;
                $this->student->save();
            }
        }

        return $this->student;
    }

    /**
     * Get all linked students for this user.
     * Méthode pour récupérer les étudiants liés via le compte student.
     * Agrège les liens famille pour chaque profil élève ayant ce user_id (plusieurs abonnés / fiches).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\Student>
     */
    public function getLinkedStudents()
    {
        if ($this->role !== self::ROLE_STUDENT) {
            return collect();
        }

        $profiles = Student::query()->where('user_id', $this->id)->get();
        if ($profiles->isEmpty()) {
            return collect();
        }

        $linked = collect();
        foreach ($profiles as $student) {
            $linked = $linked->merge($student->getAllLinkedStudents());
        }

        return $linked->unique('id')->values();
    }

    /**
     * Max bénéficiaires sur une instance pour étendre le foyer via l'abonnement (évite fuites si pivot mal configurée).
     */
    private const HOUSEHOLD_SUBSCRIPTION_INSTANCE_MAX_STUDENTS = 24;

    protected static function booted(): void
    {
        // Compte désactivé : ses jetons d'accès sont révoqués immédiatement.
        static::updated(function (User $user) {
            if ($user->wasChanged('is_active') && $user->is_active === false) {
                $user->tokens()->delete();
            }
        });

        // Suppression du compte de référence d'un groupe fusionné : le plus ancien des
        // autres comptes le remplace, sinon la clé (nullOnDelete) défusionnerait tout le groupe.
        static::deleting(function (User $user) {
            if ($user->household_root_id === null) {
                $user->promoteNextHouseholdRoot();
            }
        });
    }

    /**
     * Ce compte (de référence) quitte son groupe fusionné : le plus ancien des autres
     * comptes devient la référence, les autres pointent vers lui. Sans effet hors groupe.
     */
    public function promoteNextHouseholdRoot(): void
    {
        $memberIds = static::query()->where('household_root_id', $this->id)->orderBy('id')->pluck('id');
        if ($memberIds->isEmpty()) {
            return;
        }

        $newRootId = $memberIds->first();
        static::query()->where('id', $newRootId)->update(['household_root_id' => null]);
        static::query()->whereIn('id', $memberIds->slice(1)->all())->update(['household_root_id' => $newRootId]);
    }

    /**
     * Comptes du groupe fusionné de ce compte (lui compris) : le compte de référence
     * (household_root_id) et tous ceux qui pointent vers lui. Chacun garde sa connexion.
     *
     * @return array<int>
     */
    public function householdAccountIds(): array
    {
        $rootId = (int) ($this->household_root_id ?? $this->id);

        return static::query()
            ->where('id', $rootId)
            ->orWhere('household_root_id', $rootId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->push((int) $this->id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * IDs de tous les élèves « du foyer » :
     * - profils students de ce compte et des comptes fusionnés avec lui ;
     * - élèves liés student_family_links ;
     * - co-bénéficiaires sur les mêmes instances d'abonnement (abonnement familial sans lien famille explicite).
     *
     * @return array<int>
     */
    public function getHouseholdStudentIds(): array
    {
        if ($this->role !== self::ROLE_STUDENT) {
            return [];
        }

        $profiles = Student::query()->whereIn('user_id', $this->householdAccountIds())->get();
        if ($profiles->isEmpty()) {
            return [];
        }

        $all = $profiles->pluck('id')->map(fn ($id) => (int) $id);
        foreach ($profiles as $student) {
            $all = $all->merge($student->getAllLinkedStudents()->pluck('id')->map(fn ($id) => (int) $id));
        }

        $seedIds = $all->unique()->values()->all();
        if ($seedIds !== []) {
            $all = $this->mergeCoBeneficiaryStudentIdsFromSharedSubscriptions($all, $seedIds);
        }

        return $all->unique()->sort()->values()->all();
    }

    /**
     * Ajoute les élèves présents sur les mêmes subscription_instances que les IDs de départ (ex. pack familial).
     *
     * @param  \Illuminate\Support\Collection<int, int>  $all
     * @param  array<int>  $seedIds
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function mergeCoBeneficiaryStudentIdsFromSharedSubscriptions(\Illuminate\Support\Collection $all, array $seedIds): \Illuminate\Support\Collection
    {
        $instanceIds = DB::table('subscription_instance_students')
            ->whereIn('student_id', $seedIds)
            ->distinct()
            ->pluck('subscription_instance_id');

        if ($instanceIds->isEmpty()) {
            return $all;
        }

        $max = self::HOUSEHOLD_SUBSCRIPTION_INSTANCE_MAX_STUDENTS;
        $eligibleInstanceIds = collect();
        foreach ($instanceIds as $instanceId) {
            $count = (int) DB::table('subscription_instance_students')
                ->where('subscription_instance_id', $instanceId)
                ->count();
            if ($count <= $max) {
                $eligibleInstanceIds->push($instanceId);
            }
        }

        if ($eligibleInstanceIds->isEmpty()) {
            return $all;
        }

        $coIds = DB::table('subscription_instance_students')
            ->whereIn('subscription_instance_id', $eligibleInstanceIds->all())
            ->pluck('student_id');

        return $all->merge($coIds->map(fn ($id) => (int) $id));
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    /**
     * Check if user is teacher
     */
    public function isTeacher(): bool
    {
        return $this->hasRole(self::ROLE_TEACHER);
    }

    /**
     * Check if user is student
     */
    public function isStudent(): bool
    {
        return $this->hasRole(self::ROLE_STUDENT);
    }

    /**
     * Check if user is club
     */
    public function isClub(): bool
    {
        return $this->hasRole(self::ROLE_CLUB);
    }

    /**
     * Les comptes club et admin donnent accès aux données de tout un club, voire de
     * la plateforme : un mot de passe seul ne suffit pas à les ouvrir. Idem pour un
     * compte double club + enseignant.
     */
    public function requiresTwoFactor(): bool
    {
        if (! config('bookyourcoach.auth.two_factor_enforced', true)) {
            return false;
        }

        // Compte double : la 2FA vaut quel que soit le rôle actif, sans quoi il
        // suffirait de basculer en enseignant pour s'en passer.
        return $this->isClub() || $this->isAdmin() || $this->hasDualProfile();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && ! empty($this->two_factor_secret);
    }

    /**
     * Exposé dans le JSON à la place du secret, masqué : le front et l'admin savent
     * si la 2FA est active sans jamais voir le secret.
     */
    public function getTwoFactorEnabledAttribute(): bool
    {
        return $this->hasTwoFactorEnabled();
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    /**
     * Check if user can act as teacher (has teacher role)
     */
    public function canActAsTeacher(): bool
    {
        return $this->isTeacher();
    }

    /**
     * Check if user can act as student (has student role)
     */
    public function canActAsStudent(): bool
    {
        return $this->isStudent();
    }
}
