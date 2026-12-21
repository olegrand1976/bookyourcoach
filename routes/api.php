<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\TeacherController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\ClubDashboardController;
use App\Http\Controllers\Api\ClubOpenSlotController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SubscriptionTemplateController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminPlanningController;

// Health check endpoint pour Docker healthcheck
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toDateTimeString(),
        // Version (fichier VERSION) et commit court du déploiement : rien de sensible.
        'version' => config('app.version'),
        'commit' => config('app.commit'),
    ], 200);
});

Route::prefix('auth')->group(function () {
    // Points d'entrée non authentifiés : limités contre le brute-force et le bourrage
    // d'identifiants (limiteurs définis dans AppServiceProvider).
    Route::post('/register', [AuthController::class, 'register'])->middleware(['throttle:auth-sensitive', \App\Http\Middleware\Antirobot::class]);
    Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:login', \App\Http\Middleware\Antirobot::class]);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['throttle:auth-sensitive', \App\Http\Middleware\Antirobot::class]);
    // Défi anti-robot (preuve de travail ALTCHA, auto-hébergé) : 204 quand le mode est off.
    Route::get('/defi', function () {
        if (\App\Http\Middleware\Antirobot::mode() === 'off') {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }
        return response()->json(\App\Http\Middleware\Antirobot::nouveauDefi())->header('Cache-Control', 'no-store');
    })->middleware('throttle:auth-sensitive');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-sensitive');

    // Seconde étape de connexion des comptes club et admin : le challenge_token remis
    // par /login après le mot de passe tient lieu d'authentification.
    Route::middleware('throttle:two-factor')->prefix('two-factor')->group(function () {
        Route::post('/setup', [\App\Http\Controllers\Api\TwoFactorController::class, 'setup']);
        Route::post('/setup/confirm', [\App\Http\Controllers\Api\TwoFactorController::class, 'confirmSetup']);
        Route::post('/challenge', [\App\Http\Controllers\Api\TwoFactorController::class, 'challenge']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', function (Request $request) {
            $user = $request->user();
            if ($user->role === User::ROLE_TEACHER) {
                $user->load('teacher');
            }

            return response()->json([
                // Ses propres NISS et IBAN : masqués par défaut sur User.
                'user' => $user->append('available_roles')->makeVisible(User::LIST_HIDDEN_SENSITIVE),
            ]);
        });
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::put('/change-password', [AuthController::class, 'changePassword']);
        // Chacun voit ses propres connexions : c'est ce qui permet de repérer
        // soi-même un accès qu'on ne reconnaît pas.
        Route::get('/login-history', [\App\Http\Controllers\Api\LoginHistoryController::class, 'mine']);

        // Réglages 2FA de son compte. Les actions qui touchent au second facteur
        // exigent mot de passe + code (voir TwoFactorSensitiveActionRequest).
        Route::prefix('two-factor')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'show']);
            Route::middleware('throttle:two-factor-account')->group(function () {
                Route::post('/recovery-codes', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'regenerateRecoveryCodes']);
                Route::post('/reconfigure', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'reconfigure']);
                Route::post('/reconfigure/confirm', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'confirmReconfigure']);
            });
            Route::delete('/trusted-devices', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'revokeAllTrustedDevices']);
            Route::delete('/trusted-devices/{id}', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'revokeTrustedDevice'])->whereNumber('id');
        });
    });
});

Route::middleware(['auth:sanctum', '2fa', 'admin'])->prefix('admin')->group(function () {
    // Routes AdminDashboardController (priorité sur AdminController pour certaines routes)
    Route::get('/dashboard', [AdminDashboardController::class, 'dashboard']);
    Route::get('/users', [AdminDashboardController::class, 'users']); // Utilise AdminDashboardController::users au lieu de AdminController::getUsers
    Route::put('/users/{id}/status', [AdminDashboardController::class, 'updateUserStatus']);
    // Historique des connexions d'un compte : réservé à l'enquête plateforme.
    Route::get('/users/{id}/login-history', [\App\Http\Controllers\Api\LoginHistoryController::class, 'forUser']);
    // Téléphone perdu : l'utilisateur refera son enrôlement à la prochaine connexion.
    Route::post('/users/{id}/two-factor/reset', [\App\Http\Controllers\Api\TwoFactorAccountController::class, 'resetForUser'])->whereNumber('id');
    
    // Routes AdminController (autres routes admin)
    Route::get('/stats', [AdminController::class, 'getStats']);
    Route::get('/users/{id}', [AdminController::class, 'getUser']);
    Route::post('/users', [AdminController::class, 'createUser']);
    Route::put('/users/{id}', [AdminController::class, 'updateUser']);
    Route::patch('/users/{id}/role', [AdminController::class, 'updateUserRole']);
    Route::post('/users/{id}/toggle-status', [AdminController::class, 'toggleUserStatus']);
    Route::post('/users/{id}/create-club', [AdminController::class, 'createClubForUser']);
    Route::get('/activities', [AdminController::class, 'getActivities']);
    Route::get('/settings', [AdminController::class, 'getAllSettings']);
    Route::put('/settings', [AdminController::class, 'updateAllSettings']);
    Route::get('/settings/{type}', [AdminController::class, 'getSettings']);
    Route::put('/settings/{type}', [AdminController::class, 'updateSettings']);
    Route::get('/system-status', [AdminController::class, 'getSystemStatus']);
    Route::post('/clear-cache', [AdminController::class, 'clearCache']);
    Route::get('/audit-logs', [AdminController::class, 'getAuditLogs']);
    Route::get('/clubs', [AdminController::class, 'getClubs']);
    Route::post('/clubs', [AdminController::class, 'createClub']);
    Route::get('/clubs/{id}', [AdminController::class, 'getClub']);
    Route::put('/clubs/{id}', [AdminController::class, 'updateClub']);
    Route::delete('/clubs/{id}', [AdminController::class, 'deleteClub']);
    Route::post('/clubs/{id}/toggle-status', [AdminController::class, 'toggleClubStatus']);
    Route::post('/clubs/upload-logo', [AdminController::class, 'uploadLogo']);
    
    // Routes pour la gestion des liens familiaux entre étudiants
    Route::prefix('students')->group(function () {
        // Récupérer les étudiants liés à un étudiant
        Route::get('/{studentId}/linked', [AdminController::class, 'getLinkedStudents']);
        
        // Lier un étudiant à un autre
        Route::post('/{studentId}/link', [AdminController::class, 'linkStudent']);
        
        // Délier un étudiant d'un autre
        Route::delete('/{studentId}/unlink/{linkedStudentId}', [AdminController::class, 'unlinkStudent']);
        
        // Récupérer tous les étudiants disponibles pour liaison (avec email)
        Route::get('/available-for-linking', [AdminController::class, 'getStudentsAvailableForLinking']);
    });
    

    // Routes pour les rapports de paie
    Route::prefix('payroll')->group(function () {
        Route::get('/reports', [App\Http\Controllers\Api\PayrollController::class, 'getReports']);
        Route::post('/generate', [App\Http\Controllers\Api\PayrollController::class, 'generate']);
        Route::get('/reports/{year}/{month}', [App\Http\Controllers\Api\PayrollController::class, 'getReportDetails']);
        Route::get('/export/{year}/{month}/csv', [App\Http\Controllers\Api\PayrollController::class, 'exportCsv']);
        Route::get('/export/{year}/{month}/pdf', [App\Http\Controllers\Api\PayrollController::class, 'exportPdf']);
    });
});

// « 2fa » : sans effet pour un enseignant simple, il couvre le compte double
// club + enseignant, qui ne doit pas échapper à la 2FA en basculant.
Route::middleware(['auth:sanctum', '2fa', 'teacher'])->prefix('teacher')->group(function () {
    Route::get('/dashboard', [TeacherController::class, 'dashboard']);
    Route::get('/dashboard-simple', [TeacherController::class, 'dashboardSimple']);
    Route::get('/profile', [TeacherController::class, 'getProfile']); // Profil de l'enseignant
    Route::put('/profile', [TeacherController::class, 'updateProfile']); // Mise à jour du profil
    Route::get('/lessons', [App\Http\Controllers\Api\LessonController::class, 'index']);
    Route::post('/lessons', [App\Http\Controllers\Api\LessonController::class, 'store']);
    Route::put('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'update']);
    Route::delete('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'destroy']);
    Route::get('/lesson-replacements', [App\Http\Controllers\Api\LessonReplacementController::class, 'index']);
    Route::post('/lesson-replacements/bulk', [App\Http\Controllers\Api\LessonReplacementController::class, 'storeBulk']);
    Route::post('/lesson-replacements', [App\Http\Controllers\Api\LessonReplacementController::class, 'store']);
    Route::post('/lesson-replacements/{id}/respond', [App\Http\Controllers\Api\LessonReplacementController::class, 'respond']);
    Route::delete('/lesson-replacements/{id}', [App\Http\Controllers\Api\LessonReplacementController::class, 'cancel']);
    Route::get('/teachers', [App\Http\Controllers\Api\TeacherController::class, 'index']); // Liste des autres enseignants
    Route::get('/students', [App\Http\Controllers\Api\TeacherController::class, 'getStudents']); // Liste des élèves
    Route::get('/students/{id}', [App\Http\Controllers\Api\TeacherController::class, 'getStudent']); // Détails d'un élève
    Route::get('/clubs', [App\Http\Controllers\Api\TeacherController::class, 'getClubs']); // Liste des clubs
    Route::get('/closure-days', [App\Http\Controllers\Api\TeacherController::class, 'closureDays']);
    Route::get('/earnings', [App\Http\Controllers\Api\TeacherController::class, 'getEarnings']); // Revenus de l'enseignant
    // Rapports de prestations reçus des clubs (fichier tel qu'envoyé)
    Route::get('/prestation-reports', [App\Http\Controllers\Api\TeacherPrestationReportController::class, 'index']);
    Route::get('/prestation-reports/{id}/download', [App\Http\Controllers\Api\TeacherPrestationReportController::class, 'download'])->whereNumber('id');
    
    // Notifications
    Route::get('/notifications', [App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [App\Http\Controllers\Api\NotificationController::class, 'unreadCount']);
    Route::post('/notifications/{id}/read', [App\Http\Controllers\Api\NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [App\Http\Controllers\Api\NotificationController::class, 'markAllAsRead']);
});

Route::middleware(['auth:sanctum', 'student', 'active.student'])->prefix('student')->group(function () {
    Route::get('/dashboard', [StudentController::class, 'dashboard']);
    
    // Profil
    Route::get('/profile', [StudentController::class, 'getProfile']);
    Route::put('/profile', [StudentController::class, 'updateProfile']);
    
    // Clubs de l'élève
    Route::get('/clubs', [StudentController::class, 'getMyClubs']);
    Route::post('/clubs', [StudentController::class, 'addClubs']);
    Route::delete('/clubs/{clubId}', [StudentController::class, 'removeClub']);
    
    // Statistiques du dashboard
    Route::get('/dashboard/stats', [App\Http\Controllers\Api\Student\DashboardController::class, 'getStats']);
    
    // Cours disponibles
    Route::get('/available-lessons', [App\Http\Controllers\Api\Student\DashboardController::class, 'getAvailableLessons']);
    
    // Historique des cours
    Route::get('/lesson-history', [App\Http\Controllers\Api\Student\DashboardController::class, 'getLessonHistory']);
    
    // Réservations
    Route::get('/closure-days', [App\Http\Controllers\Api\Student\DashboardController::class, 'closureDays']);
    Route::get('/bookings', [App\Http\Controllers\Api\Student\DashboardController::class, 'getBookings']);
    Route::post('/bookings', [App\Http\Controllers\Api\Student\DashboardController::class, 'createBooking']);
    Route::get('/bookings/{id}/cancellation-policy', [App\Http\Controllers\Api\Student\DashboardController::class, 'cancellationPolicy']);
    Route::match(['put', 'post'], '/bookings/{id}/cancel', [App\Http\Controllers\Api\Student\DashboardController::class, 'cancelBooking']);
    Route::post('/bookings/{id}/cancellation-certificate/resubmit', [App\Http\Controllers\Api\Student\DashboardController::class, 'resubmitCancellationCertificate']);
    
    // Préférences
    Route::get('/disciplines', [App\Http\Controllers\Api\Student\PreferencesController::class, 'getDisciplines']);
    Route::get('/preferences/advanced', [App\Http\Controllers\Api\Student\PreferencesController::class, 'getPreferences']);
    Route::post('/preferences/advanced', [App\Http\Controllers\Api\Student\PreferencesController::class, 'addPreference']);
    Route::put('/preferences/advanced', [App\Http\Controllers\Api\Student\PreferencesController::class, 'updatePreferences']);
    Route::delete('/preferences/advanced', [App\Http\Controllers\Api\Student\PreferencesController::class, 'removePreference']);
    
    // Abonnements
    Route::get('/subscriptions/available', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'availableSubscriptions']);
    Route::get('/subscriptions', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'mySubscriptions']);
    Route::post('/subscriptions/create-checkout-session', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'createCheckoutSession']);
    Route::get('/subscriptions/checkout-status', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'confirmCheckoutSession']);
    Route::post('/subscriptions', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'subscribe']);
    Route::post('/subscriptions/{instanceId}/renew', [App\Http\Controllers\Api\StudentSubscriptionController::class, 'renew']);
    
    // Gestion des comptes liés (famille)
    Route::get('/linked-accounts', [StudentController::class, 'getLinkedAccounts']);
    Route::post('/switch-account/{studentId}', [StudentController::class, 'switchAccount']);
    Route::get('/active-account', [StudentController::class, 'getActiveAccount']);

    // Compte famille : enfants rattachés via code d'invitation
    Route::get('/family/children', [\App\Http\Controllers\Api\Student\FamilyController::class, 'index']);
    Route::post('/family/link-child', [\App\Http\Controllers\Api\Student\FamilyController::class, 'linkChild'])
        ->middleware('throttle:family-link');
    Route::delete('/family/children/{studentId}', [\App\Http\Controllers\Api\Student\FamilyController::class, 'unlinkChild']);
});

// Webhook Stripe (route publique, sans authentification)
Route::post('/stripe/webhook', [App\Http\Controllers\Api\StripeWebhookController::class, 'handleWebhook']);

// Routes publiques
Route::get('/activity-types', function() {
    return response()->json([
        'success' => true,
        'data' => [
            ['id' => 1, 'name' => 'Équitation', 'icon' => 'horse', 'description' => 'Sports équestres et monte à cheval'],
            ['id' => 2, 'name' => 'Natation', 'icon' => 'swimmer', 'description' => 'Sports aquatiques et natation'],
            ['id' => 3, 'name' => 'Fitness', 'icon' => 'dumbbell', 'description' => 'Musculation et remise en forme'],
            ['id' => 4, 'name' => 'Sports collectifs', 'icon' => 'futbol', 'description' => 'Football, basketball, volleyball'],
            ['id' => 5, 'name' => 'Arts martiaux', 'icon' => 'fist-raised', 'description' => 'Karaté, judo, taekwondo'],
            ['id' => 6, 'name' => 'Danse', 'icon' => 'music', 'description' => 'Danse classique, moderne, hip-hop'],
            ['id' => 7, 'name' => 'Tennis', 'icon' => 'table-tennis', 'description' => 'Tennis de table et tennis'],
            ['id' => 8, 'name' => 'Gymnastique', 'icon' => 'child', 'description' => 'Gymnastique artistique et rythmique'],
        ]
    ]);
});

// Disciplines - Route publique (utilisée par le profil club)
Route::get('/disciplines', [App\Http\Controllers\Api\DisciplineController::class, 'index']);
Route::get('/disciplines/{id}', [App\Http\Controllers\Api\DisciplineController::class, 'show']);
Route::get('/disciplines/by-activity/{activityTypeId}', [App\Http\Controllers\Api\DisciplineController::class, 'byActivityType']);

// Clubs - Route publique pour l'inscription (liste des clubs actifs)
Route::get('/clubs/public', function() {
    $clubs = \App\Models\Club::where('is_active', true)
        ->select('id', 'name', 'city', 'postal_code')
        ->orderBy('name')
        ->get();
    
    return response()->json([
        'success' => true,
        'data' => $clubs
    ]);
});

Route::middleware(['auth:sanctum', '2fa', 'club'])->prefix('club')->group(function () {
    Route::get('/dashboard', [ClubDashboardController::class, 'dashboard']);
    Route::get('/planning/opening-hours', [AdminPlanningController::class, 'openingHours']);
    Route::get('/qr-code', function(Request $request) {
        $user = $request->user();
        $club = $user->getFirstClub();
        if (!$club) {
            return response()->json(['success' => false, 'message' => 'Club non trouvé'], 404);
        }
        return app(\App\Http\Controllers\Api\QrCodeController::class)->getClubQrCode($club->id);
    });
    Route::get('/diagnose-columns', [ClubController::class, 'diagnoseColumns'])->middleware('internal.tools'); // Diagnostic (hors production)
    Route::get('/profile', [ClubController::class, 'getProfile']);
    Route::put('/profile', [ClubController::class, 'updateProfile']);
    Route::get('/custom-specialties', [ClubController::class, 'getCustomSpecialties']);
    Route::get('/teachers', [ClubController::class, 'getTeachers']);
    Route::post('/teachers', [ClubController::class, 'createTeacher']);
    Route::put('/teachers/{teacherId}', [ClubController::class, 'updateTeacher']);
    Route::delete('/teachers/{teacherId}', [ClubController::class, 'deleteTeacher']);
    Route::post('/teachers/{teacherId}/resend-invitation', [ClubController::class, 'resendTeacherInvitation']);
    Route::get('/students', [ClubController::class, 'getStudents']);
    Route::get('/students/check-active-subscription', [StudentController::class, 'checkActiveSubscriptionForCourseType']);
    Route::post('/students', [StudentController::class, 'store']);
    Route::patch('/students/bulk-subscription-creation-block', [StudentController::class, 'bulkSetSubscriptionCreationBlocked']);
    Route::post('/students/bulk-archive', [StudentController::class, 'bulkArchive']);
    Route::get('/students/available-for-linking', [StudentController::class, 'getAvailableForLinkingForClub']);
    Route::get('/students/{studentId}/linked', [StudentController::class, 'getLinkedForClub']);
    Route::post('/students/{studentId}/link', [StudentController::class, 'linkForClub']);
    Route::delete('/students/{studentId}/unlink/{linkedStudentId}', [StudentController::class, 'unlinkForClub']);
    Route::post('/students/{studentId}/separate-account', [StudentController::class, 'separateAccountForClub']);
    // Code d'invitation parent (enfants sans email)
    Route::get('/students/{studentId}/invite-code', [StudentController::class, 'getInviteCode']);
    Route::post('/students/{studentId}/invite-code/regenerate', [StudentController::class, 'regenerateInviteCode']);
    Route::get('/students/{studentId}/history', [StudentController::class, 'history']);
    Route::patch('/students/{studentId}/toggle-status', [StudentController::class, 'toggleStatus']);
    Route::patch('/students/{studentId}/block-flags', [StudentController::class, 'updateBlockFlags']);
    Route::post('/students/{studentId}/resend-invitation', [StudentController::class, 'resendInvitation']);
    Route::put('/students/{studentId}', [StudentController::class, 'update']);
    Route::delete('/students/{studentId}', [ClubController::class, 'removeStudent']);
    // Abonnements du club
    // Veille abonnements en fin de vie (avant /subscriptions/{id})
    Route::get('/subscriptions/expiring', [App\Http\Controllers\Api\ClubSubscriptionExpiryController::class, 'index']);
    Route::get('/subscriptions/end-tracking', [App\Http\Controllers\Api\ClubSubscriptionEndTrackingController::class, 'index']);
    Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    Route::post('/subscriptions', [SubscriptionController::class, 'store']);
    Route::get('/subscriptions/{id}', [SubscriptionController::class, 'show']);
    Route::put('/subscriptions/{id}', [SubscriptionController::class, 'update']);
    Route::delete('/subscriptions/{id}', [SubscriptionController::class, 'destroy']);
    Route::post('/subscriptions/{id}/restore', [SubscriptionController::class, 'restore']);
    // Créneaux ouverts
    Route::get('/open-slots', [ClubOpenSlotController::class, 'index']);
    Route::post('/open-slots', [ClubOpenSlotController::class, 'store']);
    Route::get('/open-slots/{id}', [ClubOpenSlotController::class, 'show']);
    Route::put('/open-slots/{id}', [ClubOpenSlotController::class, 'update']);
    Route::delete('/open-slots/{id}', [ClubOpenSlotController::class, 'destroy']);
    // Lettres de volontariat
    Route::get('/volunteer-letters/pdf/{teacherId}', [\App\Http\Controllers\Api\VolunteerLetterController::class, 'downloadPdf']);
    Route::post('/volunteer-letters/send/{teacherId}', [\App\Http\Controllers\Api\VolunteerLetterController::class, 'sendToTeacher']);
    Route::post('/volunteer-letters/send-all', [\App\Http\Controllers\Api\VolunteerLetterController::class, 'sendToAll']);
    Route::get('/volunteer-letters/history', [\App\Http\Controllers\Api\VolunteerLetterController::class, 'history']);
    // Communications générales (email enseignants / élèves)
    Route::get('/communications/recipient-counts', [\App\Http\Controllers\Api\ClubCommunicationController::class, 'recipientCounts']);
    Route::get('/communications/contacts', [\App\Http\Controllers\Api\ClubCommunicationController::class, 'contacts']);
    Route::get('/communications/history', [\App\Http\Controllers\Api\ClubCommunicationController::class, 'history']);
    Route::post('/communications/send', [\App\Http\Controllers\Api\ClubCommunicationController::class, 'send']);
    // Gestion des types de cours pour les créneaux
    Route::put('/open-slots/{id}/course-types', [ClubOpenSlotController::class, 'updateCourseTypes']);
    
    // Gestion des créneaux récurrents (réservations d'abonnements)
    Route::get('/recurring-slots', [\App\Http\Controllers\Api\RecurringSlotController::class, 'index']);
    Route::get('/recurring-slots/diagnostics', [\App\Http\Controllers\Api\RecurringSlotController::class, 'diagnostics']);
    Route::get('/recurring-slots/{id}', [\App\Http\Controllers\Api\RecurringSlotController::class, 'show']);
    Route::post('/recurring-slots/{id}/release', [\App\Http\Controllers\Api\RecurringSlotController::class, 'release']);
    Route::post('/recurring-slots/{id}/reactivate', [\App\Http\Controllers\Api\RecurringSlotController::class, 'reactivate']);
    Route::post('/recurring-slots/{id}/materialize-lesson', [\App\Http\Controllers\Api\RecurringSlotController::class, 'materializeLesson']);
    Route::post('/recurring-slots/{id}/regenerate-future-lessons', [\App\Http\Controllers\Api\RecurringSlotController::class, 'regenerateFutureLessons']);

    // Proposition de planning : moins de coût moniteurs, mêmes horaires, validation un par un (Q593, Q594)
    Route::get('/planning-proposals/{date}', [\App\Http\Controllers\Api\ClubPlanningCompactionController::class, 'show']);
    Route::post('/planning-proposals/{date}/recompute', [\App\Http\Controllers\Api\ClubPlanningCompactionController::class, 'recompute']);
    Route::post('/planning-proposals/{date}/apply', [\App\Http\Controllers\Api\ClubPlanningCompactionController::class, 'apply']);
    Route::post('/planning-proposals/{date}/reject', [\App\Http\Controllers\Api\ClubPlanningCompactionController::class, 'reject']);

    // Jours de fermeture / congés (planning)
    Route::get('/closure-days', [\App\Http\Controllers\Api\ClubClosureDayController::class, 'index']);
    Route::get('/closure-days/impact', [\App\Http\Controllers\Api\ClubClosureDayController::class, 'impact']);
    Route::post('/closure-days', [\App\Http\Controllers\Api\ClubClosureDayController::class, 'upsert'])->middleware('throttle:club-closure');

    // Boîte e-mail commune du club (messagerie miroir, docs/SPEC_MESSAGERIE_MIROIR.md) — responsables du club
    Route::prefix('mailbox')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\ClubMailboxController::class, 'show']);
        Route::post('/', [\App\Http\Controllers\Api\ClubMailboxController::class, 'connect'])->middleware('throttle:club-mailbox');
        Route::post('/disconnect', [\App\Http\Controllers\Api\ClubMailboxController::class, 'disconnect'])->middleware('throttle:club-mailbox');
        Route::post('/sync', [\App\Http\Controllers\Api\ClubMailboxController::class, 'sync'])->middleware('throttle:club-mailbox-sync');
        Route::get('/counters', [\App\Http\Controllers\Api\ClubMailboxController::class, 'counters']);
        Route::get('/folders', [\App\Http\Controllers\Api\ClubMailboxController::class, 'folders'])->middleware('throttle:club-mailbox-action');
        Route::put('/signature', [\App\Http\Controllers\Api\ClubMailboxController::class, 'signature']);
        Route::match(['get', 'put'], '/notification-settings', [\App\Http\Controllers\Api\ClubMailboxController::class, 'notificationSettings']);
        Route::get('/assignees', [\App\Http\Controllers\Api\ClubMailboxLinkController::class, 'assignees']);
        Route::get('/link/students', [\App\Http\Controllers\Api\ClubMailboxLinkController::class, 'students']);
        Route::get('/link/lessons', [\App\Http\Controllers\Api\ClubMailboxLinkController::class, 'lessons']);
        Route::post('/send', [\App\Http\Controllers\Api\ClubMailboxSendController::class, 'send'])->middleware('throttle:club-mailbox-send');
        Route::get('/sent', [\App\Http\Controllers\Api\ClubMailboxSendController::class, 'index']);
        Route::get('/messages', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'index']);
        Route::get('/messages/{id}', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'show'])->whereNumber('id');
        Route::patch('/messages/{id}', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'update'])->whereNumber('id');
        Route::get('/messages/{id}/draft', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'draft'])->whereNumber('id');
        Route::post('/messages/{id}/seen', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'seen'])
            ->whereNumber('id')->middleware('throttle:club-mailbox-action');
        Route::post('/messages/{id}/archive', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'archive'])
            ->whereNumber('id')->middleware('throttle:club-mailbox-action');
        Route::post('/messages/{id}/trash', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'trash'])
            ->whereNumber('id')->middleware('throttle:club-mailbox-action');
        Route::post('/messages/{id}/move', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'move'])
            ->whereNumber('id')->middleware('throttle:club-mailbox-action');
        Route::get('/messages/{id}/attachments/{index}', [\App\Http\Controllers\Api\ClubMailboxMessageController::class, 'attachment'])
            ->whereNumber('id')->whereNumber('index')->middleware('throttle:club-mailbox-attachment');
    });
    
    // Planning avancé (suggestions, statistiques, vérifications)
    Route::post('/planning/suggest-optimal-slot', [App\Http\Controllers\Api\ClubPlanningController::class, 'suggestOptimalSlot']);
    Route::post('/planning/check-availability', [App\Http\Controllers\Api\ClubPlanningController::class, 'checkAvailability']);
    Route::post('/planning/recurring-advice', [App\Http\Controllers\Api\ClubPlanningController::class, 'recurringAdvice']);
    Route::get('/planning/statistics', [App\Http\Controllers\Api\ClubPlanningController::class, 'getStatistics']);
    Route::get('/planning/availability-by-week', [App\Http\Controllers\Api\ClubPlanningController::class, 'availabilityByWeek']);
    // Cours (suppression depuis le planning club)
    Route::get('/lessons/{id}/deletion-preview', [App\Http\Controllers\Api\LessonController::class, 'deletionPreview']);
    Route::delete('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'destroy']);
    // Certificats médicaux en attente (liste pour le bloc planning)
    Route::get('/lesson-action-logs', [App\Http\Controllers\Api\ClubLessonActionLogController::class, 'index']);
    Route::get('/lessons/cancelled', [App\Http\Controllers\Api\ClubCancelledLessonController::class, 'index']);
    Route::post('/lessons/{id}/reactivate', [App\Http\Controllers\Api\ClubCancelledLessonController::class, 'reactivate']);
    Route::get('/lessons/pending-certificates', [App\Http\Controllers\Api\ClubCancellationCertificateController::class, 'pendingCertificates']);
    // Validation / refus certificat médical (annulation élève)
    Route::get('/lessons/{id}/cancellation-certificate/download', [App\Http\Controllers\Api\ClubCancellationCertificateController::class, 'download']);
    Route::post('/lessons/{id}/cancellation-certificate/accept', [App\Http\Controllers\Api\ClubCancellationCertificateController::class, 'accept']);
    Route::post('/lessons/{id}/cancellation-certificate/reject', [App\Http\Controllers\Api\ClubCancellationCertificateController::class, 'reject']);
    Route::post('/lessons/{id}/cancellation-certificate/close', [App\Http\Controllers\Api\ClubCancellationCertificateController::class, 'close']);
    // Modèles d'abonnements
    Route::get('/subscription-templates', [App\Http\Controllers\Api\SubscriptionTemplateController::class, 'index']);
    Route::post('/subscription-templates', [App\Http\Controllers\Api\SubscriptionTemplateController::class, 'store']);
    Route::put('/subscription-templates/{id}', [App\Http\Controllers\Api\SubscriptionTemplateController::class, 'update']);
    Route::delete('/subscription-templates/{id}', [App\Http\Controllers\Api\SubscriptionTemplateController::class, 'destroy']);
    
    // Abonnements (créés depuis les modèles)
    Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    Route::post('/subscriptions', [SubscriptionController::class, 'store']);
    // Routes spécifiques AVANT les routes génériques avec {id}
    Route::post('/subscriptions/assign', [SubscriptionController::class, 'assignToStudent']);
    Route::post('/subscriptions/recalculate', [SubscriptionController::class, 'recalculateAll']);
    Route::get('/subscriptions/counter-repair/preview', [App\Http\Controllers\Api\ClubSubscriptionCounterRepairController::class, 'preview']);
    Route::post('/subscriptions/counter-repair/apply', [App\Http\Controllers\Api\ClubSubscriptionCounterRepairController::class, 'apply']);
    // Remise en cohérence cours ↔ abonnements (carnets consommés dans l'ordre), annulable par élève
    Route::get('/subscriptions/rebalance/audit', [App\Http\Controllers\Api\ClubSubscriptionRebalanceController::class, 'audit']);
    Route::get('/subscriptions/rebalance/students/{studentId}', [App\Http\Controllers\Api\ClubSubscriptionRebalanceController::class, 'show']);
    Route::post('/subscriptions/rebalance/students/{studentId}/apply', [App\Http\Controllers\Api\ClubSubscriptionRebalanceController::class, 'apply']);
    Route::post('/subscriptions/rebalance/{rebalanceId}/revert', [App\Http\Controllers\Api\ClubSubscriptionRebalanceController::class, 'revert']);
    // Fiche élève : planifier l'avenir (séries prolongées tant qu'un abonnement est actif)
    Route::post('/students/{studentId}/plan-future', [App\Http\Controllers\Api\ClubStudentFuturePlanningController::class, 'store']);
    Route::post('/subscriptions/{instanceId}/close', [SubscriptionController::class, 'close']);
    Route::put('/subscriptions/{instanceId}/est-legacy', [SubscriptionController::class, 'updateEstLegacy']);
    Route::put('/subscriptions/{instanceId}/last-subscription', [App\Http\Controllers\Api\ClubSubscriptionEndTrackingController::class, 'updateLastSubscription'])->whereNumber('instanceId');
    Route::put('/subscriptions/instances/{instanceId}', [SubscriptionController::class, 'updateInstance']);
    Route::get('/subscriptions/instances/{instanceId}/history', [SubscriptionController::class, 'getInstanceHistory']);
    Route::get('/subscription-instances/{instanceId}/future-lessons', [SubscriptionController::class, 'getFutureLessons']);
    Route::get('/subscriptions/{id}', [SubscriptionController::class, 'show']);
    Route::delete('/subscriptions/{id}', [SubscriptionController::class, 'destroy']);
    // Route spécifique AVANT les routes génériques students/{id}
    Route::get('/students/{studentId}/subscriptions', [SubscriptionController::class, 'studentSubscriptions']);
    Route::post('/subscriptions/{instanceId}/renew', [SubscriptionController::class, 'renew']);
    // Analyse prédictive IA
    Route::get('/predictive-analysis', [App\Http\Controllers\Api\PredictiveAnalysisController::class, 'getAnalysis']);
    Route::get('/predictive-analysis/alerts', [App\Http\Controllers\Api\PredictiveAnalysisController::class, 'getCriticalAlerts']);
    
    // Notifications
    Route::get('/notifications', [App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [App\Http\Controllers\Api\NotificationController::class, 'unreadCount']);
    Route::post('/notifications/{id}/read', [App\Http\Controllers\Api\NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [App\Http\Controllers\Api\NotificationController::class, 'markAllAsRead']);
    
    // Routes pour les rapports de paie du club
    Route::prefix('payroll')->group(function () {
        Route::get('/reports', [App\Http\Controllers\Api\ClubPayrollController::class, 'getReports']);
        Route::post('/generate', [App\Http\Controllers\Api\ClubPayrollController::class, 'generate']);
        Route::get('/reports/{year}/{month}/lines', [App\Http\Controllers\Api\ClubPayrollController::class, 'getReportLines']);
        Route::get('/reports/{year}/{month}', [App\Http\Controllers\Api\ClubPayrollController::class, 'getReportDetails']);
        Route::post('/reports/{year}/{month}/reload', [App\Http\Controllers\Api\ClubPayrollController::class, 'reloadReport']);
        // Mois validé (Q378 = b) : instantané figé, comparaison au calcul du jour, dévalidation motivée
        Route::post('/reports/{year}/{month}/validate', [App\Http\Controllers\Api\ClubPayrollController::class, 'validateMonth'])->middleware('throttle:club-payroll-validation');
        Route::post('/reports/{year}/{month}/unvalidate', [App\Http\Controllers\Api\ClubPayrollController::class, 'unvalidateMonth'])->middleware('throttle:club-payroll-validation');
        Route::get('/reports/{year}/{month}/comparison', [App\Http\Controllers\Api\ClubPayrollController::class, 'compareMonth']);
        Route::get('/reports/{year}/{month}/teachers/{teacherId}/payments', [App\Http\Controllers\Api\ClubPayrollController::class, 'getTeacherPaymentsDetails']);
        Route::put('/reports/{year}/{month}/teachers/{teacherId}/payments', [App\Http\Controllers\Api\ClubPayrollController::class, 'updatePayments']);
        Route::get('/export/{year}/{month}/csv', [App\Http\Controllers\Api\ClubPayrollController::class, 'exportCsv']);
        // Rapports de prestations à contrôler (xlsx par enseignant, zip du mois, envoi par e-mail)
        Route::get('/reports/{year}/{month}/prestations', [App\Http\Controllers\Api\ClubPayrollPrestationReportController::class, 'index']);
        Route::get('/reports/{year}/{month}/prestations/zip', [App\Http\Controllers\Api\ClubPayrollPrestationReportController::class, 'downloadAll']);
        Route::get('/reports/{year}/{month}/prestations/{teacherId}/xlsx', [App\Http\Controllers\Api\ClubPayrollPrestationReportController::class, 'download'])->whereNumber('teacherId');
        Route::post('/reports/{year}/{month}/prestations/send', [App\Http\Controllers\Api\ClubPayrollPrestationReportController::class, 'send'])->middleware('throttle:30,1');
    });

    // Générateur de posts réseaux sociaux (Activibe CM)
    Route::prefix('social-generator')->group(function () {
        Route::get('/planning', [App\Http\Controllers\Api\ClubSocialGeneratorController::class, 'planning']);
        Route::post('/planning/generate', [App\Http\Controllers\Api\ClubSocialGeneratorController::class, 'generate'])->middleware('throttle:club-ai-generation');
        Route::put('/posts/{id}', [App\Http\Controllers\Api\ClubSocialGeneratorController::class, 'update']);
        Route::post('/posts/{id}/regenerate-image', [App\Http\Controllers\Api\ClubSocialGeneratorController::class, 'regenerateImage'])->middleware('throttle:club-ai-generation');
    });
});

// Routes pour les types de cours - accessibles à tous les utilisateurs authentifiés
Route::middleware(['auth:sanctum', '2fa'])->group(function () {
    Route::get('/course-types', [App\Http\Controllers\Api\CourseTypeController::class, 'index']);
});

// Routes QR Code - accessibles aux utilisateurs authentifiés
Route::middleware(['auth:sanctum', '2fa'])->prefix('qr-code')->group(function () {
    // Lecture seule ; la création du code passe par POST.
    Route::get('/user/{userId}', [App\Http\Controllers\Api\QrCodeController::class, 'getUserQrCode'])->whereNumber('userId');
    Route::post('/user/{userId}', [App\Http\Controllers\Api\QrCodeController::class, 'generateUserQrCode'])->whereNumber('userId');
    Route::get('/club/{clubId}', [App\Http\Controllers\Api\QrCodeController::class, 'getClubQrCode']);
    Route::post('/club/{clubId}/regenerate', [App\Http\Controllers\Api\QrCodeController::class, 'regenerateClubQrCode']);
    Route::post('/scan', [App\Http\Controllers\Api\QrCodeController::class, 'scanQrCode']);
});

// Routes pour les cours (lessons) - accessibles aux clubs, enseignants et étudiants
// « 2fa » : ces routes sont ouvertes aux clubs, un jeton club sans 2FA ne doit pas y passer.
Route::middleware(['auth:sanctum', '2fa'])->group(function () {
    // IMPORTANT: Les routes spécifiques AVANT les routes avec paramètres dynamiques {id}
    Route::get('/lessons/slot-occupants', [App\Http\Controllers\Api\LessonController::class, 'getSlotOccupants']);
    
    Route::get('/lessons', [App\Http\Controllers\Api\LessonController::class, 'index']);
    Route::post('/lessons', [App\Http\Controllers\Api\LessonController::class, 'store']);
    Route::get('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'show']);
    Route::put('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'update']);
    Route::put('/lessons/{id}/subscription', [App\Http\Controllers\Api\LessonController::class, 'updateSubscription']);
    Route::delete('/lessons/{id}', [App\Http\Controllers\Api\LessonController::class, 'destroy']);
    Route::post('/lessons/{id}/cancel-with-future', [App\Http\Controllers\Api\LessonController::class, 'cancelWithFuture']);
});

// Routes de debug : outils de développement, fermées en production (404)
Route::middleware(['internal.tools', 'auth:sanctum', '2fa'])->prefix('debug')->group(function () {
    Route::get('/course-types-filtering', [App\Http\Controllers\Api\DebugController::class, 'checkCourseTypesFiltering']);
    Route::get('/slot/{id}', [App\Http\Controllers\Api\DebugController::class, 'checkSlot']);
});
