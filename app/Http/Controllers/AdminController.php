<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Club;
use App\Models\Student;
use App\Models\AuditLog;
use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * @OA\Tag(
 *     name="Admin",
 *     description="Administration endpoints"
 * )
 */
class AdminController extends BaseController
{
    public function __construct()
    {
        // Le middleware 'admin' est appliqué au niveau des routes
        // Pas besoin de middleware Sanctum ici pour éviter SIGSEGV
    }

    /**
     * @OA\Get(
     *     path="/api/admin/stats",
     *     summary="Get platform statistics",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(response=200, description="Statistics retrieved successfully")
     * )
     */
    public function getStats()
    {
        try {
            // Statistiques générales avec les noms de clés attendus par les tests
            $stats = [
                'users' => User::count(), // Nom attendu par les tests
                'clubs' => Club::count(), // Nom attendu par les tests
                'total_users' => User::count(),
                'total_teachers' => User::where('role', 'teacher')->count(),
                'total_students' => User::where('role', 'student')->count(),
                'total_clubs' => Club::count(),
                'total_lessons' => \App\Models\Lesson::count(),
                'total_payments' => \App\Models\Payment::count(),
                'revenue_this_month' => \App\Models\Payment::where('status', 'succeeded')
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->sum('amount') ?? 0,
            ];

            // Récupérer les utilisateurs récents
            $recentUsers = User::orderBy('created_at', 'desc')->limit(5)->get();

            // Récupérer les activités récentes
            $recentActivities = AuditLog::with('user')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'action' => $log->action,
                        'message' => $this->formatActivityMessage($log),
                        'created_at' => $log->created_at,
                        'user' => $log->user ? $log->user->name : 'Système',
                    ];
                });

            return response()->json([
                'success' => true,
                'stats' => $stats,
                'recentUsers' => $recentUsers,
                'recentActivities' => $recentActivities
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/admin/users",
     *     summary="Get users list for admin",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", @OA\Schema(type="string")),
     *     @OA\Parameter(name="role", in="query", @OA\Schema(type="string")),
     *     @OA\Parameter(name="status", in="query", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Users retrieved successfully")
     * )
     */
    public function getUsers(Request $request)
    {
        $query = User::with(['clubs']); // Charger les clubs associés

        // Filtres
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $is_active = $request->status === 'active';
            $query->where('is_active', $is_active);
        }

        $perPage = $request->get('per_page', 10);
        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // S'assurer que la pagination est correctement sérialisée avec toutes les clés
        return response()->json($users);
    }

    /**
     * @OA\Get(
     *     path="/api/admin/users/{id}",
     *     summary="Get single user details",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="User retrieved successfully"),
     *     @OA\Response(response=404, description="User not found")
     * )
     */
    public function getUser($id)
    {
        $user = User::with(['clubs', 'student'])->findOrFail($id);

        // Si l'utilisateur a le rôle "club" mais n'a pas de club associé, en créer un automatiquement
        $clubCreated = null;
        if ($user->role === 'club' && $user->clubs()->count() === 0) {
            try {
                $club = Club::create([
                    'name' => $user->name,
                    'description' => 'Club créé automatiquement',
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'street' => $user->street,
                    'street_number' => $user->street_number,
                    'postal_code' => $user->postal_code,
                    'city' => $user->city,
                    'country' => $user->country ?? 'Belgium',
                    'is_active' => true,
                ]);

                // Lier l'utilisateur au club en tant que propriétaire
                $user->clubs()->attach($club->id, [
                    'role' => 'owner',
                    'is_admin' => true,
                    'joined_at' => now(),
                ]);

                $clubCreated = $club;

                // Recharger la relation clubs
                $user->load('clubs');

                // Log de la création du club
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'club_auto_created_on_view',
                    'model_type' => 'Club',
                    'model_id' => $club->id,
                    'data' => ['user_id' => $user->id, 'user_name' => $user->name],
                ]);
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la création automatique du club à la consultation: ' . $e->getMessage());
            }
        }

        return response()->json([
            'user' => $user,
            'club_auto_created' => $clubCreated ? true : false
        ]);
    }

    /**
     * @OA\Post(
     *     path="/api/admin/users",
     *     summary="Create a new user",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"name","email","password","role"},
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="email", type="string"),
     *             @OA\Property(property="password", type="string"),
     *             @OA\Property(property="password_confirmation", type="string"),
     *             @OA\Property(property="role", type="string", enum={"admin","teacher","student"})
     *         )
     *     ),
     *     @OA\Response(response=201, description="User created successfully")
     * )
     */
    public function createUser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                // Vérifier l'unicité uniquement pour le rôle spécifié
                Rule::unique('users')->where(function ($query) use ($request) {
                    return $query->where('role', $request->role);
                }),
            ],
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:admin,teacher,student,club',
            'phone' => 'nullable|string|max:20',
            'birth_date' => 'nullable|date',
            'street' => 'nullable|string|max:255',
            'street_number' => 'nullable|string|max:20',
            'postal_code' => 'nullable|string|max:10',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Construire le nom complet
        $fullName = trim($request->first_name . ' ' . $request->last_name);

        $user = User::create([
            'name' => $fullName,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'phone' => $request->phone,
            'birth_date' => $request->birth_date,
            'street' => $request->street,
            'street_number' => $request->street_number,
            'postal_code' => $request->postal_code,
            'city' => $request->city,
            'country' => $request->country,
            'is_active' => true,
            'status' => 'active',
        ]);

        // Log de l'action
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'user_created',
            'model_type' => 'User',
            'model_id' => $user->id,
            'data' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role],
        ]);

        return response()->json($user, 201);
    }

    /**
     * @OA\Put(
     *     path="/api/admin/users/{id}",
     *     summary="Update a user",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="email", type="string"),
     *             @OA\Property(property="role", type="string", enum={"admin","teacher","student"})
     *         )
     *     ),
     *     @OA\Response(response=200, description="User updated successfully")
     * )
     */
    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        // Utiliser le rôle de la requête s'il est fourni, sinon celui de l'utilisateur existant
        $role = $request->input('role', $user->role);

        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|required|string|max:255',
            'last_name' => 'sometimes|required|string|max:255',
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                // Vérifier l'unicité uniquement pour le rôle spécifié
                Rule::unique('users')->where(function ($query) use ($role) {
                    return $query->where('role', $role);
                })->ignore($id),
            ],
            'role' => 'sometimes|required|in:admin,teacher,student,club',
            'phone' => 'nullable|string|max:20',
            'birth_date' => 'nullable|date',
            'street' => 'nullable|string|max:255',
            'street_number' => 'nullable|string|max:20',
            'postal_code' => 'nullable|string|max:10',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $oldData = $user->toArray();
        
        // Préparer les données de mise à jour
        $updateData = $request->only([
            'first_name', 'last_name', 'email', 'role', 'phone', 
            'birth_date', 'street', 'street_number', 'postal_code', 
            'city', 'country'
        ]);
        
        // Reconstruire le nom complet si first_name ou last_name sont modifiés
        if (isset($updateData['first_name']) || isset($updateData['last_name'])) {
            $firstName = $updateData['first_name'] ?? $user->first_name;
            $lastName = $updateData['last_name'] ?? $user->last_name;
            $updateData['name'] = trim($firstName . ' ' . $lastName);
        }
        
        $user->update($updateData);

        // Si le rôle est changé vers "club" et que l'utilisateur n'a pas de club, en créer un
        $clubCreated = null;
        if (isset($updateData['role']) && $updateData['role'] === 'club' && $user->clubs()->count() === 0) {
            try {
                $club = Club::create([
                    'name' => $user->name,
                    'description' => 'Club créé automatiquement',
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'street' => $user->street,
                    'street_number' => $user->street_number,
                    'postal_code' => $user->postal_code,
                    'city' => $user->city,
                    'country' => $user->country ?? 'Belgium',
                    'is_active' => true,
                ]);

                // Lier l'utilisateur au club en tant que propriétaire
                $user->clubs()->attach($club->id, [
                    'role' => 'owner',
                    'is_admin' => true,
                    'joined_at' => now(),
                ]);

                $clubCreated = $club;

                // Log de la création du club
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'club_auto_created',
                    'model_type' => 'Club',
                    'model_id' => $club->id,
                    'data' => ['user_id' => $user->id, 'user_name' => $user->name],
                ]);
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la création automatique du club: ' . $e->getMessage());
            }
        }

        // Log de l'action
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'user_updated',
            'model_type' => 'User',
            'model_id' => $user->id,
            'data' => [
                'old' => $oldData, 
                'new' => $user->toArray(),
                'club_created' => $clubCreated ? $clubCreated->id : null
            ],
        ]);

        return response()->json([
            'user' => $user,
            'club' => $clubCreated,
            'message' => $clubCreated ? 'Utilisateur modifié et club créé automatiquement' : null
        ]);
    }

    /**
     * @OA\Patch(
     *     path="/api/admin/users/{id}/toggle-status",
     *     summary="Toggle user active status",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="User status toggled successfully")
     * )
     */
    public function toggleUserStatus($id)
    {
        $user = User::findOrFail($id);

        // Empêcher la désactivation du dernier admin
        if ($user->role === 'admin' && $user->is_active) {
            $activeAdmins = User::where('role', 'admin')->where('is_active', true)->count();
            if ($activeAdmins <= 1) {
                return response()->json(['message' => 'Impossible de désactiver le dernier administrateur'], 422);
            }
        }

        $user->is_active = !$user->is_active;
        $user->status = $user->is_active ? 'active' : 'inactive';
        $user->save();

        // Log de l'action
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'user_status_toggled',
            'model_type' => 'User',
            'model_id' => $user->id,
            'data' => ['status' => $user->status],
        ]);

        return response()->json($user);
    }

    /**
     * @OA\Post(
     *     path="/api/admin/users/{id}/create-club",
     *     summary="Create a club for a user",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Club created successfully"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function createClubForUser($id)
    {
        $user = User::with(['clubs'])->findOrFail($id);

        // Vérifier que l'utilisateur a le rôle "club"
        if ($user->role !== 'club') {
            return response()->json([
                'message' => 'L\'utilisateur doit avoir le rôle "club" pour créer un club'
            ], 422);
        }

        // Vérifier si l'utilisateur a déjà un club
        if ($user->clubs()->count() > 0) {
            return response()->json([
                'message' => 'L\'utilisateur a déjà un club associé',
                'club' => $user->clubs->first()
            ], 422);
        }

        try {
            $club = Club::create([
                'name' => $user->name,
                'description' => 'Club créé automatiquement',
                'email' => $user->email,
                'phone' => $user->phone,
                'street' => $user->street,
                'street_number' => $user->street_number,
                'postal_code' => $user->postal_code,
                'city' => $user->city,
                'country' => $user->country ?? 'Belgium',
                'is_active' => true,
            ]);

            // Lier l'utilisateur au club en tant que propriétaire
            $user->clubs()->attach($club->id, [
                'role' => 'owner',
                'is_admin' => true,
                'joined_at' => now(),
            ]);

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'club_created_for_user',
                'model_type' => 'Club',
                'model_id' => $club->id,
                'data' => ['user_id' => $user->id, 'user_name' => $user->name],
            ]);

            return response()->json([
                'message' => 'Club créé avec succès',
                'club' => $club
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la création du club',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Patch(
     *     path="/api/admin/users/{id}/role",
     *     summary="Update user role",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"role"},
     *             @OA\Property(property="role", type="string", enum={"admin", "teacher", "student", "club"})
     *         )
     *     ),
     *     @OA\Response(response=200, description="User role updated successfully")
     * )
     */
    public function updateUserRole(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'role' => 'required|in:admin,teacher,student,club',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $oldRole = $user->role;
        $newRole = $request->role;

        // Empêcher le changement de rôle du dernier admin
        if ($oldRole === 'admin' && $newRole !== 'admin') {
            $activeAdmins = User::where('role', 'admin')->where('is_active', true)->count();
            if ($activeAdmins <= 1) {
                return response()->json([
                    'message' => 'Impossible de modifier le rôle du dernier administrateur'
                ], 422);
            }
        }

        $user->role = $newRole;
        $user->save();

        // Si le nouveau rôle est "club" et que l'utilisateur n'a pas de club, en créer un
        $clubCreated = null;
        if ($newRole === 'club' && $user->clubs()->count() === 0) {
            try {
                $club = Club::create([
                    'name' => $user->name,
                    'description' => 'Club créé automatiquement',
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'street' => $user->street,
                    'street_number' => $user->street_number,
                    'postal_code' => $user->postal_code,
                    'city' => $user->city,
                    'country' => $user->country ?? 'Belgium',
                    'is_active' => true,
                ]);

                // Lier l'utilisateur au club en tant que propriétaire
                $user->clubs()->attach($club->id, [
                    'role' => 'owner',
                    'is_admin' => true,
                    'joined_at' => now(),
                ]);

                $clubCreated = $club;

                // Log de la création du club
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'club_auto_created',
                    'model_type' => 'Club',
                    'model_id' => $club->id,
                    'data' => ['user_id' => $user->id, 'user_name' => $user->name],
                ]);
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la création automatique du club: ' . $e->getMessage());
            }
        }

        // Log de l'action
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'user_role_updated',
            'model_type' => 'User',
            'model_id' => $user->id,
            'data' => [
                'old_role' => $oldRole, 
                'new_role' => $newRole,
                'club_created' => $clubCreated ? $clubCreated->id : null
            ],
        ]);

        return response()->json([
            'message' => $clubCreated 
                ? 'Rôle modifié avec succès et club créé automatiquement'
                : 'Rôle modifié avec succès',
            'user' => $user,
            'club' => $clubCreated
        ]);
    }

    /**
     * @OA\Get(
     *     path="/api/admin/activities",
     *     summary="Get recent admin activities",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="limit", in="query", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Activities retrieved successfully")
     * )
     */
    public function getActivities(Request $request)
    {
        $limit = $request->get('limit', 10);

        $activities = AuditLog::with('user')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'message' => $this->formatActivityMessage($log),
                    'time' => $log->created_at->diffForHumans(),
                    'icon' => $this->getActivityIcon($log->action),
                    'user' => $log->user ? $log->user->name : 'Système',
                ];
            });

        return response()->json(['data' => $activities]);
    }

    /**
     * Get all system settings
     */
    public function getAllSettings()
    {
        try {
            $settings = [
                'general' => $this->getDefaultSettings('general'),
                'booking' => $this->getDefaultSettings('booking'),
                'payment' => $this->getDefaultSettings('payment'),
                'notifications' => $this->getDefaultSettings('notifications'),
            ];
            return response()->json($settings);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Erreur lors du chargement des paramètres'], 500);
        }
    }

    /**
     * Get system settings
     */
    public function getSettings($type)
    {
        try {
            // Pour l'instant, retourner des paramètres par défaut basés sur le type
            $defaultSettings = $this->getDefaultSettings($type);
            return response()->json($defaultSettings);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Erreur lors du chargement des paramètres'], 500);
        }
    }

    /**
     * Update all settings from form data
     * Accepts format: { "settings": [{"key": "general.platform_name", "value": "..."}, ...] }
     */
    public function updateAllSettings(Request $request)
    {
        try {
            $request->validate([
                'settings' => 'required|array',
                'settings.*.key' => 'required|string',
                'settings.*.value' => 'required',
            ]);

            $settings = $request->input('settings', []);
            $errors = [];

            // Traiter chaque paramètre
            foreach ($settings as $setting) {
                $key = $setting['key'];
                $value = $setting['value'];

                // Extraire le type et le nom du paramètre (ex: "general.platform_name" -> type: "general", name: "platform_name")
                if (strpos($key, '.') === false) {
                    $errors[] = "Clé invalide: {$key}";
                    continue;
                }

                [$type, $name] = explode('.', $key, 2);

                // Valider selon le type (seulement si des règles existent pour ce champ)
                try {
                    // Obtenir les règles de validation pour ce type
                    $allRules = $this->getValidationRulesForType($type);
                    
                    // Si le champ a des règles de validation, valider
                    if (isset($allRules[$name])) {
                        $validator = \Validator::make(
                            [$name => $value], 
                            [$name => $allRules[$name]]
                        );
                        if ($validator->fails()) {
                            foreach ($validator->errors()->all() as $error) {
                                $errors[] = "{$key}: {$error}";
                            }
                            continue;
                        }
                    }
                    // Si le champ n'a pas de règles, on l'accepte (champ optionnel ou nouveau)
                } catch (\Exception $e) {
                    // Si le type n'est pas reconnu, continuer quand même (peut être un nouveau type)
                    // Mais loguer l'erreur pour debug
                    \Log::warning("Erreur validation paramètre {$key}: " . $e->getMessage());
                }

                // Sauvegarder dans la base de données
                AppSetting::updateOrCreate(
                    [
                        'key' => $key,
                        'group' => $type
                    ],
                    [
                        'value' => $this->serializeAppSettingValue($value),
                        'type' => $this->getValueType($value)
                    ]
                );
            }

            if (!empty($errors)) {
                \Log::error('AdminSettings validation errors', ['errors' => $errors]);
                return response()->json([
                    'success' => false,
                    'message' => 'Certains paramètres sont invalides',
                    'errors' => $errors
                ], 422);
            }

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'settings_updated',
                'model_type' => 'Settings',
                'data' => ['settings' => $settings],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Paramètres sauvegardés avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la sauvegarde des paramètres: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update system settings
     */
    public function updateSettings(Request $request, $type)
    {
        try {
            $settings = $request->all();

            // Valider les données selon le type
            $validator = $this->validateSettings($settings, $type);
            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Données invalides',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Sauvegarder chaque paramètre dans la base de données
            foreach ($settings as $key => $value) {
                AppSetting::updateOrCreate(
                    [
                        'key' => "{$type}.{$key}",
                        'group' => $type
                    ],
                    [
                        'value' => $this->serializeAppSettingValue($value),
                        'type' => $this->getValueType($value)
                    ]
                );
            }

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'settings_updated',
                'model_type' => 'Settings',
                'data' => ['type' => $type, 'settings' => $settings],
            ]);

            return response()->json([
                'message' => 'Paramètres mis à jour avec succès',
                'settings' => $settings
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la mise à jour des paramètres: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get default settings by type
     */
    private function getDefaultSettings($type)
    {
        // Récupérer les paramètres depuis la base de données ou utiliser les valeurs par défaut
        $defaultSettings = $this->getDefaultSettingsArray($type);
        $savedSettings = AppSetting::where('group', $type)->get();

        // Fusionner les paramètres sauvegardés avec les valeurs par défaut
        foreach ($savedSettings as $setting) {
            $key = str_replace($type . '.', '', $setting->key);
            $value = $setting->value;

            // Convertir selon le type
            switch ($setting->type) {
                case 'boolean':
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
                case 'integer':
                    $value = (int)$value;
                    break;
                case 'array':
                    $value = json_decode($value, true);
                    break;
                case 'float':
                    $value = (float)$value;
                    break;
                default:
                    // string - garder tel quel
                    break;
            }

            $defaultSettings[$key] = $value;
        }

        return $defaultSettings;
    }

    /**
     * Get default settings array by type
     */
    private function getDefaultSettingsArray($type)
    {
        switch ($type) {
            case 'general':
                return [
                    'platform_name' => 'activibe',
                    'logo_url' => '/logo.svg',
                    'contact_email' => 'contact@activibe.fr',
                    'contact_phone' => '+33 1 23 45 67 89',
                    'timezone' => 'Europe/Brussels',
                    'company_address' => 'activibe\nBelgique'
                ];

            case 'booking':
                return [
                    'min_booking_hours' => 2,
                    'max_booking_days' => 30,
                    'cancellation_hours' => 24,
                    'default_lesson_duration' => 60,
                    'auto_confirm_bookings' => true,
                    'send_reminder_emails' => true,
                    'allow_student_cancellation' => true
                ];

            case 'payment':
                return [
                    'platform_commission' => 10,
                    'vat_rate' => 21,
                    'default_currency' => 'EUR',
                    'payout_delay_days' => 7,
                    'stripe_enabled' => true,
                    'auto_payout' => false
                ];

            case 'notification':
                return [
                    'email_new_booking' => true,
                    'email_booking_cancelled' => true,
                    'email_payment_received' => true,
                    'email_lesson_reminder' => true,
                    'sms_new_booking' => false,
                    'sms_lesson_reminder' => false
                ];

            default:
                return [];
        }
    }

    /**
     * Get validation rules for a specific type
     */
    private function getValidationRulesForType($type)
    {
        $rules = [];

        switch ($type) {
            case 'general':
                $rules = [
                    'platform_name' => 'required|string|max:255',
                    'contact_email' => 'required|email|max:255',
                    'contact_phone' => 'nullable|string|max:50',
                    'timezone' => 'required|string|max:50',
                    'company_address' => 'nullable|string|max:1000',
                    'logo_url' => 'nullable|string|max:500', // Ajout pour logo_url
                ];
                break;

            case 'booking':
                $rules = [
                    'min_booking_hours' => 'required|integer|min:1|max:48',
                    'max_booking_days' => 'required|integer|min:1|max:365',
                    'cancellation_hours' => 'required|integer|min:1|max:168',
                    'default_lesson_duration' => 'required|integer|min:15|max:480',
                    'auto_confirm_bookings' => 'required|boolean',
                    'send_reminder_emails' => 'required|boolean',
                    'allow_student_cancellation' => 'required|boolean'
                ];
                break;

            case 'payment':
                $rules = [
                    'platform_commission' => 'required|numeric|min:0|max:50',
                    'vat_rate' => 'required|numeric|min:0|max:100',
                    'default_currency' => 'required|string|size:3',
                    'payout_delay_days' => 'required|integer|min:1|max:30',
                    'stripe_enabled' => 'required|boolean',
                    'auto_payout' => 'required|boolean'
                ];
                break;

            case 'notification':
                $rules = [
                    'email_new_booking' => 'required|boolean',
                    'email_booking_cancelled' => 'required|boolean',
                    'email_payment_received' => 'required|boolean',
                    'email_lesson_reminder' => 'required|boolean',
                    'sms_new_booking' => 'required|boolean',
                    'sms_lesson_reminder' => 'required|boolean'
                ];
                break;

            default:
                $rules = [];
                break;
        }

        return $rules;
    }

    /**
     * Validate settings based on type
     */
    private function validateSettings($settings, $type)
    {
        $rules = $this->getValidationRulesForType($type);

        switch ($type) {
            case 'general':
                // Règles déjà définies dans getValidationRulesForType
                break;

            case 'booking':
                $rules = [
                    'min_booking_hours' => 'required|integer|min:1|max:48',
                    'max_booking_days' => 'required|integer|min:1|max:365',
                    'cancellation_hours' => 'required|integer|min:1|max:168',
                    'default_lesson_duration' => 'required|integer|min:15|max:480',
                    'auto_confirm_bookings' => 'required|boolean',
                    'send_reminder_emails' => 'required|boolean',
                    'allow_student_cancellation' => 'required|boolean'
                ];
                break;

            case 'payment':
                $rules = [
                    'platform_commission' => 'required|numeric|min:0|max:50',
                    'vat_rate' => 'required|numeric|min:0|max:100',
                    'default_currency' => 'required|string|size:3',
                    'payout_delay_days' => 'required|integer|min:1|max:30',
                    'stripe_enabled' => 'required|boolean',
                    'auto_payout' => 'required|boolean'
                ];
                break;

            case 'notification':
                $rules = [
                    'email_new_booking' => 'required|boolean',
                    'email_booking_cancelled' => 'required|boolean',
                    'email_payment_received' => 'required|boolean',
                    'email_lesson_reminder' => 'required|boolean',
                    'sms_new_booking' => 'required|boolean',
                    'sms_lesson_reminder' => 'required|boolean'
                ];
                break;
        }

        return Validator::make($settings, $rules);
    }

    /**
     * Get value type for database storage
     */
    private function serializeAppSettingValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            return json_encode($value);
        }

        return (string) $value;
    }

    private function getValueType($value)
    {
        if (is_bool($value)) {
            return 'boolean';
        } elseif (is_int($value)) {
            return 'integer';
        } elseif (is_float($value)) {
            return 'float';
        } elseif (is_array($value)) {
            return 'array';
        } else {
            return 'string';
        }
    }

    /**
     * Get system status
     */
    public function getSystemStatus()
    {
        $services = [
            [
                'name' => 'API Backend',
                'status' => 'online',
                'description' => 'Service principal'
            ],
            [
                'name' => 'Base de données',
                'status' => $this->checkDatabaseStatus(),
                'description' => 'MySQL'
            ],
            [
                'name' => 'Cache Redis',
                'status' => $this->checkRedisStatus(),
                'description' => 'Cache en mémoire'
            ],
            [
                'name' => 'Stockage',
                'status' => $this->checkStorageStatus(),
                'description' => 'Fichiers'
            ],
        ];

        return response()->json(['services' => $services]);
    }

    /**
     * Clear application cache
     */
    public function clearCache()
    {
        try {
            Artisan::call('cache:clear');
            Artisan::call('config:clear');
            Artisan::call('route:clear');
            Artisan::call('view:clear');

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'cache_cleared',
                'model_type' => 'System',
                'data' => ['timestamp' => now()],
            ]);

            return response()->json(['message' => 'Cache vidé avec succès']);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Erreur lors du vidage du cache'], 500);
        }
    }

    /**
     * Helpers
     */
    private function formatActivityMessage($log)
    {
        $messages = [
            'user_created' => 'Utilisateur créé : ' . ($log->data['name'] ?? 'N/A'),
            'user_updated' => 'Utilisateur modifié : ' . ($log->data['new']['name'] ?? 'N/A'),
            'user_status_toggled' => 'Statut utilisateur modifié',
            'settings_updated' => 'Paramètres système mis à jour',
            'cache_cleared' => 'Cache système vidé',
        ];

        return $messages[$log->action] ?? $log->action;
    }

    private function getActivityIcon($action)
    {
        $icons = [
            'user_created' => 'helmet',
            'user_updated' => 'saddle',
            'user_status_toggled' => 'horseshoe',
            'settings_updated' => 'trophy',
            'cache_cleared' => 'horse',
        ];

        return $icons[$action] ?? 'horseshoe';
    }

    private function checkDatabaseStatus()
    {
        try {
            DB::connection()->getPdo();
            return 'online';
        } catch (\Exception $e) {
            return 'offline';
        }
    }

    private function checkRedisStatus()
    {
        try {
            Cache::store('redis')->put('test', 'value', 1);
            return 'online';
        } catch (\Exception $e) {
            return 'offline';
        }
    }

    private function checkStorageStatus()
    {
        try {
            return Storage::disk('public')->exists('') ? 'online' : 'offline';
        } catch (\Exception $e) {
            return 'offline';
        }
    }

    /**
     * @OA\Get(
     *     path="/api/admin/audit-logs",
     *     summary="Get audit logs",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="action",
     *         in="query",
     *         description="Filter by action",
     *         required=false,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Parameter(
     *         name="limit",
     *         in="query",
     *         description="Number of logs to return",
     *         required=false,
     *         @OA\Schema(type="integer", default=50)
     *     ),
     *     @OA\Response(response=200, description="Audit logs retrieved successfully")
     * )
     */
    public function getAuditLogs(Request $request)
    {
        $query = AuditLog::query();

        // Filtres
        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $limit = $request->get('limit', 50);
        $logs = $query->with('user')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'description' => $this->getActivityDescription($log),
                    'icon' => $this->getActivityIcon($log->action),
                    'user' => $log->user ? [
                        'id' => $log->user->id,
                        'name' => $log->user->name,
                        'email' => $log->user->email,
                    ] : null,
                    'data' => $log->data,
                    'ip_address' => $log->ip_address,
                    'user_agent' => $log->user_agent,
                    'created_at' => $log->created_at->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'success' => true,
            'logs' => $logs,
            'total' => $logs->count(),
        ]);
    }

    // =================================
    // GESTION DES CLUBS
    // =================================

    /**
     * @OA\Get(
     *     path="/api/admin/clubs",
     *     summary="Get all clubs",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(response=200, description="Clubs retrieved successfully")
     * )
     */
    public function getClubs()
    {
        $clubs = Club::with(['users' => function ($query) {
            $query->select('users.id', 'users.name', 'users.email', 'users.role')
                ->withPivot('role', 'is_admin', 'joined_at');
        }])
            ->withCount(['users', 'teachers', 'students', 'admins'])
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return response()->json($clubs);
    }

    /**
     * @OA\Post(
     *     path="/api/admin/clubs",
     *     summary="Create a new club",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"name", "email"},
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="phone", type="string"),
     *             @OA\Property(property="description", type="string"),
     *             @OA\Property(property="address", type="string"),
     *             @OA\Property(property="city", type="string"),
     *             @OA\Property(property="postal_code", type="string"),
     *             @OA\Property(property="website", type="string"),
     *             @OA\Property(property="facilities", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="disciplines", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="max_students", type="integer"),
     *             @OA\Property(property="subscription_price", type="number")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Club created successfully")
     * )
     */
    public function createClub(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:clubs,email',
            'phone' => 'nullable|string|max:20',
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:10',
            'country' => 'nullable|string|max:255',
            'website' => 'nullable|url',
            'facilities' => 'nullable|array',
            'facilities.*' => 'string|max:255',
            'disciplines' => 'nullable|array',
            'disciplines.*' => 'string|max:255',
            'max_students' => 'nullable|integer|min:1',
            'subscription_price' => 'nullable|numeric|min:0',
            'terms_and_conditions' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $club = Club::create($request->all());

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'club_created',
                'description' => "Club créé: {$club->name}",
                'model_type' => Club::class,
                'model_id' => $club->id,
                'changes' => $club->toArray()
            ]);

            return response()->json([
                'message' => 'Club créé avec succès',
                'club' => $club
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la création du club',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/admin/clubs/{id}",
     *     summary="Get a specific club",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(response=200, description="Club retrieved successfully")
     * )
     */
    public function getClub($id)
    {
        $club = Club::with(['users' => function ($query) {
            $query->select('users.id', 'users.name', 'users.email', 'users.role')
                ->withPivot('role', 'is_admin', 'joined_at');
        }])->findOrFail($id);

        return response()->json($club);
    }

    /**
     * @OA\Put(
     *     path="/api/admin/clubs/{id}",
     *     summary="Update a club",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(ref="#/components/schemas/Club")
     *     ),
     *     @OA\Response(response=200, description="Club updated successfully")
     * )
     */
    public function updateClub(Request $request, $id)
    {
        $club = Club::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:clubs,email,' . $id,
            'phone' => 'nullable|string|max:20',
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:10',
            'country' => 'nullable|string|max:255',
            'website' => 'nullable|url',
            'facilities' => 'nullable|array',
            'facilities.*' => 'string|max:255',
            'disciplines' => 'nullable|array',
            'disciplines.*' => 'string|max:255',
            'max_students' => 'nullable|integer|min:1',
            'subscription_price' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'terms_and_conditions' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $originalData = $club->toArray();
            $club->update($request->all());

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'club_updated',
                'description' => "Club modifié: {$club->name}",
                'model_type' => Club::class,
                'model_id' => $club->id,
                'changes' => [
                    'before' => $originalData,
                    'after' => $club->fresh()->toArray()
                ]
            ]);

            return response()->json([
                'message' => 'Club mis à jour avec succès',
                'club' => $club->fresh()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la mise à jour du club',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Delete(
     *     path="/api/admin/clubs/{id}",
     *     summary="Delete a club",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(response=200, description="Club deleted successfully")
     * )
     */
    public function deleteClub($id)
    {
        $club = Club::findOrFail($id);

        try {
            $clubName = $club->name;
            $club->delete();

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'club_deleted',
                'description' => "Club supprimé: {$clubName}",
                'model_type' => Club::class,
                'model_id' => $id,
                'changes' => ['deleted' => $club->toArray()]
            ]);

            return response()->json([
                'message' => 'Club supprimé avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la suppression du club',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/admin/clubs/{id}/toggle-status",
     *     summary="Toggle club active status",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(response=200, description="Club status updated successfully")
     * )
     */
    public function toggleClubStatus($id)
    {
        $club = Club::findOrFail($id);

        try {
            $club->is_active = !$club->is_active;
            $club->save();

            $status = $club->is_active ? 'activé' : 'désactivé';

            // Log de l'action
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'club_status_changed',
                'description' => "Club {$status}: {$club->name}",
                'model_type' => Club::class,
                'model_id' => $club->id,
                'changes' => ['is_active' => $club->is_active]
            ]);

            return response()->json([
                'message' => "Club {$status} avec succès",
                'club' => $club
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors du changement de statut',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/admin/upload-logo",
     *     summary="Upload platform logo",
     *     tags={"Admin"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="logo", type="string", format="binary")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="Logo uploaded successfully")
     * )
     */
    public function uploadLogo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'logo' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048' // pas de SVG (script servi depuis notre domaine)
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $file = $request->file('logo');
            $filename = 'logo_' . time() . '.' . $file->getClientOriginalExtension();

            // Stocker dans public/storage/logos
            $path = $file->storeAs('logos', $filename, 'public');
            $url = '/storage/' . $path;

            // Mettre à jour le paramètre logo_url
            AppSetting::updateOrCreate(
                ['key' => 'logo_url'],
                ['value' => $url, 'type' => 'general']
            );

            return response()->json([
                'message' => 'Logo uploadé avec succès',
                'url' => $url
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de l\'upload',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Récupérer les étudiants liés à un étudiant donné.
     * 
     * @param int $studentId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getLinkedStudents($studentId)
    {
        try {
            $student = Student::with(['linkedStudents.user', 'linkedFromStudents.user'])->findOrFail($studentId);
            
            // Récupérer tous les étudiants liés (bidirectionnel)
            $linkedStudents = $student->getAllLinkedStudents();
            
            // Formater les données pour la réponse
            $formatted = $linkedStudents->map(function ($linkedStudent) use ($student) {
                return [
                    'id' => $linkedStudent->id,
                    'name' => $linkedStudent->name,
                    'email' => $linkedStudent->user?->email ?? null,
                    'user_id' => $linkedStudent->user_id,
                    'relationship_type' => $linkedStudent->pivot->relationship_type ?? null,
                    'linked_at' => $linkedStudent->pivot->created_at ?? null,
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $formatted
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des étudiants liés',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Lier un étudiant à un autre.
     * 
     * @param int $studentId
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function linkStudent($studentId, Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'linked_student_id' => 'required|integer|exists:students,id',
                'relationship_type' => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::notIn([\App\Services\FamilyLinkService::MERGE_RELATIONSHIP])],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Erreur de validation',
                    'errors' => $validator->errors()
                ], 422);
            }

            $primaryStudent = Student::findOrFail($studentId);
            $linkedStudentId = $request->input('linked_student_id');
            $linkedStudent = Student::findOrFail($linkedStudentId);

            // Vérifications
            if ($primaryStudent->id === $linkedStudent->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Un étudiant ne peut pas être lié à lui-même'
                ], 422);
            }

            // Seul le compte principal (primary) doit avoir un user_id pour que le titulaire puisse voir les liés
            if (!$primaryStudent->user_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Seul un élève avec compte (email) peut être le compte principal'
                ], 422);
            }

            // Vérifier si le lien existe déjà (dans un sens ou l'autre)
            $existingLink = DB::table('student_family_links')
                ->where(function ($query) use ($primaryStudent, $linkedStudentId) {
                    $query->where('primary_student_id', $primaryStudent->id)
                          ->where('linked_student_id', $linkedStudentId);
                })
                ->orWhere(function ($query) use ($primaryStudent, $linkedStudentId) {
                    $query->where('primary_student_id', $linkedStudentId)
                          ->where('linked_student_id', $primaryStudent->id);
                })
                ->first();

            if ($existingLink) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ces deux étudiants sont déjà liés'
                ], 422);
            }

            $adminId = Auth::id();
            $relationshipType = $request->input('relationship_type');

            // Si les deux ont un compte : lien bidirectionnel (les deux voient l'autre). Sinon : une seule ligne (primary avec email -> lié)
            if ($linkedStudent->user_id) {
                DB::table('student_family_links')->insert([
                    [
                        'primary_student_id' => $primaryStudent->id,
                        'linked_student_id' => $linkedStudentId,
                        'relationship_type' => $relationshipType,
                        'created_by' => $adminId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'primary_student_id' => $linkedStudentId,
                        'linked_student_id' => $primaryStudent->id,
                        'relationship_type' => $relationshipType,
                        'created_by' => $adminId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                ]);
            } else {
                DB::table('student_family_links')->insert([
                    'primary_student_id' => $primaryStudent->id,
                    'linked_student_id' => $linkedStudentId,
                    'relationship_type' => $relationshipType,
                    'created_by' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Log de l'action
            AuditLog::create([
                'user_id' => $adminId,
                'action' => 'link_students',
                'model_type' => Student::class,
                'model_id' => $primaryStudent->id,
                'description' => "Liaison créée entre l'étudiant {$primaryStudent->id} et l'étudiant {$linkedStudentId}",
                'metadata' => [
                    'primary_student_id' => $primaryStudent->id,
                    'linked_student_id' => $linkedStudentId,
                    'relationship_type' => $relationshipType,
                ]
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Les étudiants ont été liés avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la liaison des étudiants',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Délier un étudiant d'un autre.
     * 
     * @param int $studentId
     * @param int $linkedStudentId
     * @return \Illuminate\Http\JsonResponse
     */
    public function unlinkStudent($studentId, $linkedStudentId)
    {
        try {
            $primaryStudent = Student::findOrFail($studentId);
            $linkedStudent = Student::findOrFail($linkedStudentId);

            // Supprimer les liens dans les deux sens
            DB::table('student_family_links')
                ->where(function ($query) use ($primaryStudent, $linkedStudentId) {
                    $query->where('primary_student_id', $primaryStudent->id)
                          ->where('linked_student_id', $linkedStudentId);
                })
                ->orWhere(function ($query) use ($primaryStudent, $linkedStudentId) {
                    $query->where('primary_student_id', $linkedStudentId)
                          ->where('linked_student_id', $primaryStudent->id);
                })
                ->delete();

            // Log de l'action
            $adminId = Auth::id();
            AuditLog::create([
                'user_id' => $adminId,
                'action' => 'unlink_students',
                'model_type' => Student::class,
                'model_id' => $primaryStudent->id,
                'description' => "Liaison supprimée entre l'étudiant {$primaryStudent->id} et l'étudiant {$linkedStudentId}",
                'metadata' => [
                    'primary_student_id' => $primaryStudent->id,
                    'linked_student_id' => $linkedStudentId,
                ]
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Les étudiants ont été déliés avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression du lien',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Récupérer tous les étudiants disponibles pour liaison (avec ou sans email).
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStudentsAvailableForLinking(Request $request)
    {
        try {
            $excludeStudentId = $request->input('exclude_student_id');

            $query = Student::with('user');

            // Exclure l'étudiant en cours de modification et ceux déjà liés
            if ($excludeStudentId) {
                $excludeStudent = Student::find($excludeStudentId);
                if ($excludeStudent) {
                    $linkedIds = $excludeStudent->getAllLinkedStudents()->pluck('id')->toArray();
                    $linkedIds[] = (int) $excludeStudentId;
                    $query->whereNotIn('id', $linkedIds);
                } else {
                    $query->where('id', '!=', $excludeStudentId);
                }
            }

            $students = $query->get();

            // Formater les données (élèves avec ou sans compte)
            $formatted = $students->map(function ($student) {
                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'email' => $student->user?->email ?? null,
                    'user_id' => $student->user_id,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des étudiants disponibles',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
