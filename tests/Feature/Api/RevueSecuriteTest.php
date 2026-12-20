<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\HideServerErrorDetails;
use App\Models\Club;
use App\Models\CourseType;
use App\Models\Discipline;
use App\Models\Lesson;
use App\Models\Location;
use App\Models\Student;
use App\Models\SubscriptionTemplate;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Revue de sécurité de décembre 2026 : contrôle d'accès des cours et abonnements,
 * données sensibles masquées, comptes désactivés, outils internes fermés en
 * production, lectures sans écriture, réponses d'erreur sans détail technique.
 */
class RevueSecuriteTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private Club $otherClub;

    private Teacher $teacher;

    private Teacher $otherTeacher;

    private Student $student;

    private Student $outsider;

    private CourseType $courseType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->club = Club::factory()->create();
        $this->otherClub = Club::factory()->create();

        $this->teacher = $this->makeTeacher('enseignant@exemple.test', $this->club);
        $this->otherTeacher = $this->makeTeacher('autre-enseignant@exemple.test', $this->otherClub);

        $this->student = $this->makeStudent('eleve@exemple.test', $this->club);
        $this->outsider = $this->makeStudent('eleve-autre-club@exemple.test', $this->otherClub);

        $discipline = Discipline::factory()->create();
        $this->courseType = CourseType::create([
            'name' => 'Cours test',
            'duration_minutes' => 60,
            'price' => 30,
            'discipline_id' => $discipline->id,
        ]);
        Location::create([
            'name' => 'Manège',
            'address' => 'Rue du test 1',
            'city' => 'Bruxelles',
            'postal_code' => '1000',
            'country' => 'Belgium',
        ]);
    }

    private function makeTeacher(string $email, Club $club): Teacher
    {
        $user = User::factory()->create([
            'email' => $email,
            'role' => User::ROLE_TEACHER,
            'is_active' => true,
            'niss' => '85010112345',
            'bank_account_number' => 'BE71096123456769',
        ]);
        $teacher = Teacher::create(['user_id' => $user->id, 'hourly_rate' => 20, 'is_available' => true]);
        $teacher->clubs()->attach($club->id, ['is_active' => true, 'joined_at' => now()]);

        return $teacher;
    }

    private function makeStudent(string $email, Club $club): Student
    {
        $user = User::factory()->create(['email' => $email, 'role' => User::ROLE_STUDENT, 'is_active' => true]);
        $student = Student::create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'first_name' => 'Eleve',
            'last_name' => 'Test',
        ]);
        DB::table('club_students')->insert([
            'club_id' => $club->id,
            'student_id' => $student->id,
            'is_active' => true,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $student;
    }

    private function clubManager(Club $club): User
    {
        $user = User::factory()->create(['role' => User::ROLE_CLUB, 'is_active' => true]);
        DB::table('club_user')->insert([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'role' => 'owner',
            'is_admin' => true,
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function lessonPayload(array $overrides = []): array
    {
        return array_merge([
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'course_type_id' => $this->courseType->id,
            'start_time' => Carbon::now()->addDays(3)->setTime(10, 0)->format('Y-m-d H:i:s'),
            'deduct_from_subscription' => false,
            'recurring_interval' => 0,
        ], $overrides);
    }

    // --- Cours : création et suppression -------------------------------------------------

    #[Test]
    public function a_student_cannot_create_a_lesson_through_the_generic_route(): void
    {
        Sanctum::actingAs($this->student->user);

        $this->postJson('/api/lessons', $this->lessonPayload(['teacher_id' => $this->otherTeacher->id]))
            ->assertStatus(403);

        $this->assertSame(0, Lesson::count());
    }

    #[Test]
    public function a_teacher_cannot_create_a_lesson_for_another_teacher(): void
    {
        Sanctum::actingAs($this->teacher->user);

        $this->postJson('/api/teacher/lessons', $this->lessonPayload(['teacher_id' => $this->otherTeacher->id]))
            ->assertStatus(403);

        $this->assertSame(0, Lesson::count());
    }

    #[Test]
    public function a_teacher_cannot_create_a_lesson_for_a_student_outside_his_clubs(): void
    {
        Sanctum::actingAs($this->teacher->user);

        $this->postJson('/api/teacher/lessons', $this->lessonPayload(['student_id' => $this->outsider->id]))
            ->assertStatus(422);

        $this->assertSame(0, Lesson::count());
    }

    #[Test]
    public function a_teacher_lesson_ignores_payroll_amounts_and_hides_personal_numbers(): void
    {
        Sanctum::actingAs($this->teacher->user);

        $response = $this->postJson('/api/teacher/lessons', $this->lessonPayload([
            'montant' => 999,
            'est_legacy' => true,
            'date_paiement' => now()->toDateString(),
        ]))->assertSuccessful();

        $lesson = Lesson::firstOrFail();
        $this->assertSame($this->club->id, (int) $lesson->club_id);
        $this->assertNull($lesson->montant);
        $this->assertStringNotContainsString('85010112345', $response->getContent());
        $this->assertStringNotContainsString('BE71096123456769', $response->getContent());
    }

    #[Test]
    public function a_club_cannot_create_a_lesson_for_a_student_of_another_club(): void
    {
        Sanctum::actingAs($this->clubManager($this->club));

        $this->postJson('/api/lessons', $this->lessonPayload(['student_id' => $this->outsider->id]))
            ->assertStatus(422);

        $this->assertSame(0, Lesson::count());
    }

    #[Test]
    public function a_student_cannot_delete_a_lesson_directly(): void
    {
        $lesson = Lesson::factory()->create([
            'teacher_id' => $this->teacher->id,
            'student_id' => $this->student->id,
            'club_id' => $this->club->id,
            'course_type_id' => $this->courseType->id,
            'status' => 'completed',
            'start_time' => now()->subDays(2),
            'end_time' => now()->subDays(2)->addHour(),
        ]);
        Sanctum::actingAs($this->student->user);

        $this->deleteJson("/api/lessons/{$lesson->id}")->assertStatus(403);

        $this->assertNotNull(Lesson::find($lesson->id));
    }

    // --- Abonnements -----------------------------------------------------------------------

    #[Test]
    public function a_student_cannot_create_or_renew_a_subscription_without_payment(): void
    {
        Sanctum::actingAs($this->student->user);

        $this->postJson('/api/student/subscriptions', ['subscription_template_id' => 1, 'started_at' => now()->toDateString()])
            ->assertStatus(403);
        $this->postJson('/api/student/subscriptions/1/renew', ['started_at' => now()->toDateString()])
            ->assertStatus(403);
    }

    #[Test]
    public function a_club_cannot_assign_a_subscription_to_a_student_of_another_club(): void
    {
        $template = SubscriptionTemplate::factory()->create(['club_id' => $this->club->id, 'is_active' => true]);
        Sanctum::actingAs($this->clubManager($this->club));

        $this->postJson('/api/club/subscriptions/assign', [
            'subscription_template_id' => $template->id,
            'student_ids' => [$this->student->id, $this->outsider->id],
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('subscription_instance_students')->count());
    }

    // --- Enseignants gérés par un club -----------------------------------------------------

    #[Test]
    public function a_club_cannot_change_the_login_email_of_a_teacher_shared_with_another_club(): void
    {
        $this->teacher->clubs()->attach($this->otherClub->id, ['is_active' => true, 'joined_at' => now()]);
        Sanctum::actingAs($this->clubManager($this->club));

        $this->putJson("/api/club/teachers/{$this->teacher->id}", ['email' => 'pirate@exemple.test'])
            ->assertStatus(403);

        $this->assertSame('enseignant@exemple.test', $this->teacher->user->fresh()->email);
    }

    #[Test]
    public function a_teacher_created_by_a_club_has_no_shared_default_password(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->clubManager($this->club));

        $this->postJson('/api/club/teachers', [
            'first_name' => 'Nouveau',
            'last_name' => 'Moniteur',
            'email' => 'nouveau-moniteur@exemple.test',
        ])->assertSuccessful();

        $user = User::where('email', 'nouveau-moniteur@exemple.test')->firstOrFail();
        $this->assertFalse(Hash::check('ActiviBe2024!', $user->password));
    }

    // --- Données sensibles -----------------------------------------------------------------

    #[Test]
    public function personal_numbers_and_invite_codes_are_hidden_by_default(): void
    {
        $user = $this->teacher->user;
        $this->assertArrayNotHasKey('niss', $user->toArray());
        $this->assertArrayNotHasKey('bank_account_number', $user->toArray());

        $child = Student::create(['first_name' => 'Enfant', 'last_name' => 'Test', 'invite_code' => 'ABCDEFGH12']);
        $this->assertArrayNotHasKey('invite_code', $child->toArray());
    }

    #[Test]
    public function the_account_owner_still_sees_his_own_personal_numbers(): void
    {
        Sanctum::actingAs($this->teacher->user);

        $this->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('user.niss', '85010112345');
        $this->getJson('/api/teacher/profile')
            ->assertOk()
            ->assertJsonPath('profile.bank_account_number', 'BE71096123456769');
    }

    // --- Comptes désactivés ----------------------------------------------------------------

    #[Test]
    public function a_deactivated_account_loses_access_and_its_tokens(): void
    {
        $user = $this->student->user;
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/auth/user')->assertOk();

        $user->update(['is_active' => false]);
        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/auth/user')->assertStatus(401);
    }

    #[Test]
    public function a_deactivated_account_with_an_open_session_is_refused(): void
    {
        $user = $this->student->user;
        $user->forceFill(['is_active' => false])->saveQuietly();
        Sanctum::actingAs($user);

        $this->getJson('/api/student/dashboard')->assertStatus(401);
    }

    // --- Outils internes et lectures sans écriture -----------------------------------------

    #[Test]
    public function internal_tools_are_closed_in_production(): void
    {
        config(['bookyourcoach.internal_tools_enabled' => false]);
        Sanctum::actingAs($this->clubManager($this->club));

        $this->getJson('/api/debug/course-types-filtering')->assertNotFound();
        $this->getJson('/api/debug/slot/1')->assertNotFound();
        $this->getJson('/api/club/diagnose-columns')->assertNotFound();
        $this->get('/docs')->assertNotFound();
    }

    #[Test]
    public function reading_a_qr_code_creates_nothing(): void
    {
        // L'image PNG demande l'extension imagick, absente de l'image de test.
        $this->partialMock(\App\Services\QrCodeService::class, function ($mock) {
            $mock->shouldReceive('generateImage')->andReturn('png');
        });
        $user = $this->teacher->user;
        Sanctum::actingAs($user);

        $this->getJson("/api/qr-code/user/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.qr_code', null);
        $this->assertNull($user->fresh()->qr_code);

        $this->postJson("/api/qr-code/user/{$user->id}")->assertOk();
        $this->assertNotNull($user->fresh()->qr_code);
    }

    #[Test]
    public function reading_a_user_as_admin_does_not_create_a_club(): void
    {
        config(['bookyourcoach.auth.two_factor_enforced' => false]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $clubUser = User::factory()->create(['role' => User::ROLE_CLUB, 'is_active' => true]);
        $clubsBefore = Club::count();
        Sanctum::actingAs($admin);

        $this->getJson("/api/admin/users/{$clubUser->id}")
            ->assertOk()
            ->assertJsonPath('club_auto_created', false);

        $this->assertSame($clubsBefore, Club::count());
    }

    // --- Réponses d'erreur -----------------------------------------------------------------

    #[Test]
    public function server_errors_never_reach_the_client_with_technical_details(): void
    {
        config(['app.debug' => false]);
        $middleware = new HideServerErrorDetails;

        $response = $middleware->handle(Request::create('/api/x'), fn () => response()->json([
            'success' => false,
            'message' => 'Erreur : SQLSTATE[23000] Duplicate entry',
            'error' => 'SQLSTATE[23000]',
            'trace' => '#0 /var/www/html/app/Http/Controllers/X.php(12)',
        ], 500));
        $this->assertSame(['success' => false, 'message' => HideServerErrorDetails::GENERIC_MESSAGE], $response->getData(true));

        $response = $middleware->handle(Request::create('/api/x'), fn () => response()->json([
            'success' => false,
            'message' => 'SQLSTATE[23000]: Integrity constraint violation',
            'trace' => 'x',
            'errors' => ['email' => ['Adresse déjà utilisée.']],
        ], 422));
        $data = $response->getData(true);
        $this->assertArrayNotHasKey('trace', $data);
        $this->assertStringNotContainsString('SQLSTATE', $data['message']);
        $this->assertSame(['email' => ['Adresse déjà utilisée.']], $data['errors']);

        $kept = $middleware->handle(Request::create('/api/x'), fn () => response()->json([
            'success' => false,
            'message' => 'Ce cours n\'est pas annulé.',
        ], 400));
        $this->assertSame('Ce cours n\'est pas annulé.', $kept->getData(true)['message']);
    }
}
