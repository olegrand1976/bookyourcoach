<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\ClientIpResolver;
use App\Services\LoginAttemptRecorder;
use App\Services\TwoFactorService;
use App\Services\Security\AccountLockout;
use App\Services\Security\SecurityEventLogger;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Mail\AdminTwoFactorActivationMail;
use Illuminate\Support\Facades\Mail;
use App\Models\Club;
use App\Models\LoginAttempt;
use App\Models\Student;
use App\Notifications\StudentWelcomeNotification;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Rôles qu'un visiteur peut choisir à l'inscription publique. */
    public const PUBLIC_SIGNUP_ROLES = [User::ROLE_TEACHER, User::ROLE_STUDENT, User::ROLE_CLUB];

    public function register(Request $request)
    {
        $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                // Vérifier l'unicité globale de l'email dans toute la table users
                Rule::unique('users', 'email'),
            ],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            // Rôles ouverts à l'inscription publique (formulaire register.vue). Un compte
            // administrateur ne se crée jamais par cette route.
            'role' => ['required', 'string', 'in:' . implode(',', self::PUBLIC_SIGNUP_ROLES)],
            'phone' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date'],
            'street' => ['nullable', 'string', 'max:255'],
            'street_number' => ['nullable', 'string', 'max:20'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            // Champs spécifiques pour les clubs
            'club_name' => ['required_if:role,club', 'string', 'max:255'],
            'club_description' => ['nullable', 'string'],
            // Champs spécifiques pour les enseignants
            'specialties' => ['nullable', 'array'],
            'experience_years' => ['nullable', 'integer', 'min:0'],
            // Champs spécifiques pour les élèves
            'club_ids' => ['nullable', 'array'],
            'club_ids.*' => ['integer', 'exists:clubs,id'],
            // Compte famille : code d'invitation enfant à rattacher
            'invite_code' => ['nullable', 'string', 'min:6', 'max:24'],
        ]);

        // Construire le nom complet
        $fullName = trim($request->first_name . ' ' . $request->last_name);

        // Utiliser une transaction pour garantir la cohérence
        DB::beginTransaction();
        
        try {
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
                'country' => $request->country ?? 'Belgium',
                'is_active' => true,
                'status' => 'active',
            ]);

            // Si c'est un club, créer automatiquement le club et lier l'utilisateur
            if ($request->role === 'club') {
                $club = Club::create([
                    'name' => $request->club_name,
                    'description' => $request->club_description,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'street' => $request->street,
                    'street_number' => $request->street_number,
                    'postal_code' => $request->postal_code,
                    'city' => $request->city,
                    'country' => $request->country ?? 'Belgium',
                    'is_active' => true,
                ]);

                // Lier l'utilisateur au club en tant que propriétaire et admin
                $user->clubs()->attach($club->id, [
                    'role' => 'owner',
                    'is_admin' => true,
                    'joined_at' => now(),
                ]);
            }

            // Si c'est un élève, créer le profil Student et lier aux clubs
            if ($request->role === 'student') {
                // Déterminer le club principal (premier club sélectionné)
                $primaryClubId = null;
                if ($request->has('club_ids') && is_array($request->club_ids) && !empty($request->club_ids)) {
                    $primaryClubId = $request->club_ids[0];
                }

                $student = Student::create([
                    'user_id' => $user->id,
                    'club_id' => $primaryClubId, // Définir le club principal lors de l'inscription
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'date_of_birth' => $request->birth_date,
                    'phone' => $request->phone,
                ]);

                // Lier l'élève aux clubs sélectionnés
                if ($request->has('club_ids') && is_array($request->club_ids) && !empty($request->club_ids)) {
                    foreach ($request->club_ids as $clubId) {
                        DB::table('club_students')->insert([
                            'club_id' => $clubId,
                            'student_id' => $student->id,
                            'is_active' => true,
                            'joined_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                // Envoyer l'email de confirmation
                try {
                    $resetToken = Password::broker()->createToken($user);
                    
                    // Si l'élève est affilié à des clubs, utiliser le premier club pour le message
                    $clubName = 'activibe';
                    if ($request->has('club_ids') && is_array($request->club_ids) && !empty($request->club_ids)) {
                        $firstClub = Club::find($request->club_ids[0]);
                        if ($firstClub) {
                            $clubName = $firstClub->name;
                        }
                    }
                    
                    $user->notify(new StudentWelcomeNotification($clubName, $resetToken));
                    
                    \Log::info('Email de confirmation envoyé à l\'élève lors de l\'inscription', [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'club_ids' => $request->club_ids ?? []
                    ]);
                } catch (\Exception $e) {
                    \Log::error('Erreur lors de l\'envoi de l\'email de confirmation à l\'élève', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage()
                    ]);
                    // Ne pas bloquer l'inscription si l'email échoue
                }
            }

            DB::commit();
            app(SecurityEventLogger::class)->log($request, SecurityEventLogger::INSCRIPTION, $user->email, $user->role);

            // Compte famille : rattachement éventuel d'un enfant via le code fourni.
            // Hors transaction principale pour ne pas annuler l'inscription en cas d'erreur de code.
            $linkedChild = null;
            $linkError = null;
            if ($request->role === 'student' && filled($request->input('invite_code'))) {
                try {
                    $linkedChild = app(\App\Services\FamilyLinkService::class)
                        ->linkChildToParent((string) $request->input('invite_code'), $user->fresh());
                } catch (\Throwable $e) {
                    $linkError = $e->getMessage();
                    \Log::warning('Rattachement enfant au register impossible', [
                        'user_id' => $user->id,
                        'reason' => $linkError,
                    ]);
                }
            }

            // Un compte club (ou admin) ne reçoit pas de jeton à l'inscription : il doit
            // d'abord configurer sa double authentification, comme au login.
            $pendingStep = app(TwoFactorService::class)->pendingStepFor($user);
            if ($pendingStep !== null) {
                return response()->json([
                    'success' => true,
                    'message' => 'Compte créé. Configurez la double authentification pour continuer.',
                    'data' => $pendingStep,
                    'user' => $user,
                    'club' => $request->role === 'club' ? $club : null,
                ], 201);
            }

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $user,
                'club' => $request->role === 'club' ? $club : null,
                'linked_child' => $linkedChild ? [
                    'id' => $linkedChild->id,
                    'name' => $linkedChild->name,
                ] : null,
                'link_error' => $linkError,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'message' => 'Une erreur est survenue lors de l\'inscription',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $recorder = app(LoginAttemptRecorder::class);
        $clientIp = app(ClientIpResolver::class)->resolve($request);
        $verrou = app(AccountLockout::class);
        $email = strtolower(trim((string) $request->input('email')));

        // Compte verrouillé après des échecs répétés, quelle que soit l'IP : même
        // réponse et même coût qu'un mauvais mot de passe, sans essayer celui-ci.
        if ($verrou->estVerrouille($email)) {
            $verrou->egaliserTemps((string) $request->input('password'));
            $recorder->recordFailure($request, $email, LoginAttempt::REASON_INVALID_CREDENTIALS);

            return response()->json([
                'message' => 'Invalid login details'
            ], 401);
        }

        if (!Auth::guard('web')->attempt($request->only('email', 'password'))) {
            // Sans cette trace, une attaque par force brute reste invisible :
            // c'est la journalisation des accès qui a permis de reconstituer
            // l'incident du 2026-09-23.
            Log::warning('Connexion refusée', [
                'email' => $request->input('email'),
                'ip' => $clientIp,
                'user_agent' => $request->userAgent(),
            ]);
            $recorder->recordFailure($request, $request->input('email'), LoginAttempt::REASON_INVALID_CREDENTIALS);
            $verrou->enregistrerEchec($request, $email);

            return response()->json([
                'message' => 'Invalid login details'
            ], 401);
        }

        // Utiliser Auth::user() au lieu de User::where() pour éviter l'ambiguïté
        // si plusieurs utilisateurs ont le même email avec des rôles différents
        // Auth::attempt() a déjà trouvé le bon utilisateur grâce au mot de passe
        $user = Auth::user();
        $verrou->effacerEchecs($email);

        // Un compte désactivé ne reçoit ni jeton ni étape 2FA.
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            Log::warning('Connexion refusée : compte désactivé', [
                'user_id' => $user->id,
                'ip' => $clientIp,
                'user_agent' => $request->userAgent(),
            ]);
            $recorder->recordFailure($request, $request->input('email'), LoginAttempt::REASON_INVALID_CREDENTIALS);

            return response()->json([
                'message' => 'Invalid login details'
            ], 401);
        }

        if ($user->role === User::ROLE_TEACHER) {
            $user->load('teacher');
        }

        // Club et admin : le mot de passe n'est que la première étape. Aucun jeton —
        // et, si la requête porte une session, aucune session authentifiée — tant que
        // le second facteur n'est pas vérifié.
        $pendingStep = app(TwoFactorService::class)->pendingStepFor($user, $request->input('device_token'));
        if ($pendingStep !== null) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
            }

            // Administrateur sans 2FA : le mot de passe seul ne permet pas de poser son
            // propre second facteur. Le lien d'activation part vers l'adresse du compte.
            if ($pendingStep['two_factor_setup_required'] && $user->isAdmin()) {
                return $this->sendAdminTwoFactorActivationLink($user, $pendingStep['challenge_token'], $clientIp, $request);
            }

            return response()->json([
                'success' => true,
                'message' => $pendingStep['two_factor_required']
                    ? 'Saisissez le code de votre application d\'authentification.'
                    : 'Configurez la double authentification pour continuer.',
                'data' => $pendingStep,
            ]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        Log::info('Connexion réussie', [
            'user_id' => $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'ip' => $clientIp,
            'user_agent' => $request->userAgent(),
        ]);
        $recorder->recordSuccess($request, $user);

        return response()->json([
            'message' => 'Login successful',
            'user' => $user->append('available_roles')->makeVisible(User::LIST_HIDDEN_SENSITIVE),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    /**
     * Envoie à l'adresse de l'administrateur le lien qui ouvre l'enrôlement 2FA ; la
     * réponse HTTP ne contient jamais le jeton.
     */
    private function sendAdminTwoFactorActivationLink(User $user, string $challengeToken, ?string $clientIp, Request $request)
    {
        $link = rtrim((string) config('app.frontend_url'), '/') . '/login?activation_2fa=' . urlencode($challengeToken);

        try {
            Mail::to($user->email)->send(new AdminTwoFactorActivationMail(
                $user->first_name ?: $user->name,
                $link,
                $clientIp,
                (string) $request->userAgent(),
            ));
        } catch (\Throwable $e) {
            Log::error('Lien d\'activation 2FA admin non envoyé', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Impossible d\'envoyer le lien d\'activation de la double authentification. Réessayez plus tard ou contactez le support.',
            ], 503);
        }

        Log::info('Lien d\'activation 2FA admin envoyé', ['user_id' => $user->id, 'ip' => $clientIp]);

        return response()->json([
            'success' => true,
            'message' => 'Un lien pour activer la double authentification vient d\'être envoyé à l\'adresse de votre compte.',
            'data' => [
                'two_factor_required' => false,
                'two_factor_setup_required' => true,
                'setup_link_sent' => true,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        try {
            $currentToken = $request->user()->currentAccessToken();
            if ($currentToken) {
                $currentToken->delete();
            } else {
                $authHeader = $request->header('Authorization');
                if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
                    $plainText = substr($authHeader, 7);
                    $pat = PersonalAccessToken::findToken($plainText);
                    if ($pat) {
                        $pat->delete();
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Logout non-critique: ' . $e->getMessage());
        }

        return response()->json(['message' => 'Logged out']);
    }

    /**
     * Envoyer un lien de réinitialisation de mot de passe
     */
    public function forgotPassword(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email',
            ]);

            $email = strtolower(trim((string) $request->input('email')));
            $generique = [
                'message' => 'Si cette adresse email existe dans notre système, un lien de réinitialisation a été envoyé.',
                'success' => true,
            ];
            app(SecurityEventLogger::class)->log($request, SecurityEventLogger::MDP_OUBLIE, $email);

            // Plafond par adresse, toutes IP confondues : un robot qui tourne sur
            // plusieurs IP n'inonde pas une boîte. Réponse identique (pas d'énumération).
            $cleOubli = 'mdp-oublie:' . SecurityEventLogger::hashIdentifier($email);
            if (RateLimiter::tooManyAttempts($cleOubli, max(1, (int) config('securite.mdp_oublie_par_heure', 5)))) {
                return response()->json($generique);
            }
            RateLimiter::hit($cleOubli, 3600);

            $status = Password::sendResetLink(
                ['email' => $email]
            );

            // Lien envoyé, adresse inconnue ou envoi trop rapproché : même réponse,
            // pour ne pas révéler quelles adresses ont un compte.
            if (in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
                return response()->json($generique);
            }

            // Gérer les différents cas d'erreur
            $statusCode = 400;
            $message = 'Une erreur est survenue lors de l\'envoi du lien de réinitialisation.';

            if ($status === Password::INVALID_USER) {
                // Ne pas révéler si l'utilisateur existe ou non pour des raisons de sécurité
                // Mais retourner quand même un succès pour éviter l'énumération d'emails
                return response()->json([
                    'message' => 'Si cette adresse email existe dans notre système, un lien de réinitialisation a été envoyé.',
                    'success' => true
                ]);
            } elseif ($status === Password::RESET_THROTTLED) {
                $statusCode = 429;
                $message = 'Trop de tentatives. Veuillez réessayer dans quelques minutes.';
            }

            return response()->json([
                'message' => $message,
                'success' => false
            ], $statusCode);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'L\'adresse email est requise et doit être valide.',
                'errors' => $e->errors(),
                'success' => false
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de l\'envoi du lien de réinitialisation: ' . $e->getMessage());
            return response()->json([
                'message' => 'Une erreur est survenue lors de l\'envoi du lien de réinitialisation.',
                'success' => false
            ], 500);
        }
    }

    /**
     * Réinitialiser le mot de passe
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password)
                ])->setRememberToken(Str::random(60));

                $user->save();

                // Réinitialisation hors session : on révoque tout, y compris les
                // jetons d'un éventuel tiers ayant eu accès au compte.
                $revoked = $user->tokens()->delete();
                // Appareils de confiance aussi : sinon un tiers qui en a obtenu un
                // sauterait encore la double authentification après le changement.
                $user->trustedDevices()->delete();
                Log::info('Mot de passe réinitialisé, jetons révoqués', [
                    'user_id' => $user->id,
                    'revoked_tokens' => $revoked,
                ]);
                // Le titulaire a prouvé qu'il tient l'adresse : le verrou tombe.
                app(AccountLockout::class)->lever($user->email);
                app(SecurityEventLogger::class)->log(request(), SecurityEventLogger::MDP_REINITIALISE, $user->email, $user->role, [
                    'jetons_revoques' => $revoked,
                ]);

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => __($status),
                'success' => true
            ]);
        }

        return response()->json([
            'message' => __($status),
            'success' => false
        ], 400);
    }

    /**
     * Changer le mot de passe de l'utilisateur connecté
     */
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
        ])->save();

        // Un changement de mot de passe doit fermer les sessions ouvertes ailleurs :
        // les jetons n'expirant pas d'eux-mêmes, sans cela la rotation ne reprenait
        // aucun accès. La session courante est conservée pour ne pas déconnecter
        // la personne au moment même où elle sécurise son compte.
        // En production l'authentification passe par la session : currentAccessToken()
        // renvoie alors un TransientToken, qui n'a pas d'id. Lire ->id dessus lèverait
        // une ErrorException — une 500 juste après avoir enregistré le nouveau mot de
        // passe. Sans jeton courant identifiable, on révoque tout.
        $currentToken = $request->user()->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken ? $currentToken->id : null;
        $revoked = $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        Log::info('Mot de passe modifié, jetons révoqués', [
            'user_id' => $user->id,
            'revoked_tokens' => $revoked,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Mot de passe modifié avec succès',
        ]);
    }

    /**
     * Mettre à jour le profil utilisateur
     */
    public function updateProfile(Request $request)
    {
        $request->validate([
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => [
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($request->user()->id),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date'],
        ]);

        try {
            $user = $request->user();
            
            $user->update(array_filter([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'name' => trim(($request->first_name ?? $user->first_name) . ' ' . ($request->last_name ?? $user->last_name)),
                'email' => $request->email,
                'phone' => $request->phone,
                'birth_date' => $request->birth_date,
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Profil mis à jour avec succès',
                'user' => $user->fresh()?->makeVisible(User::LIST_HIDDEN_SENSITIVE)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du profil',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
