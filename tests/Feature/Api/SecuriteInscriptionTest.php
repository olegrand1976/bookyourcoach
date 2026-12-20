<?php

namespace Tests\Feature\Api;

use App\Mail\AdminTwoFactorActivationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Inscription, connexion et données sensibles : un visiteur ne devient jamais administrateur,
 * un compte désactivé ne se connecte pas, un admin sans 2FA ne pose pas son second facteur
 * avec le seul mot de passe.
 */
class SecuriteInscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'MotDePasseSolide2026';

    private function payload(string $role): array
    {
        return [
            'first_name' => 'Test',
            'last_name' => 'Inscription',
            'email' => $role.'-inscription@exemple.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => $role,
            'club_name' => 'Club test',
        ];
    }

    #[Test]
    public function public_signup_never_creates_an_admin(): void
    {
        $this->postJson('/api/auth/register', $this->payload('admin'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'admin-inscription@exemple.test']);
        $this->assertSame(0, User::where('role', User::ROLE_ADMIN)->count());
    }

    #[Test]
    public function public_signup_keeps_the_roles_of_the_signup_form(): void
    {
        $this->assertSame(
            [User::ROLE_TEACHER, User::ROLE_STUDENT, User::ROLE_CLUB],
            \App\Http\Controllers\Api\AuthController::PUBLIC_SIGNUP_ROLES
        );
        $this->postJson('/api/auth/register', $this->payload(User::ROLE_STUDENT))->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'student-inscription@exemple.test', 'role' => User::ROLE_STUDENT]);
    }

    #[Test]
    public function a_deactivated_account_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'desactive@exemple.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_TEACHER,
            'status' => 'active',
            'is_active' => false,
        ]);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(401)
            ->assertJsonMissingPath('access_token')
            ->assertJsonMissingPath('data.challenge_token');
        $this->assertSame(0, $user->tokens()->count());
    }

    #[Test]
    public function an_admin_without_two_factor_receives_the_activation_link_by_email_only(): void
    {
        Mail::fake();
        $admin = User::factory()->withoutTwoFactor()->create([
            'email' => 'admin@exemple.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.setup_link_sent', true)
            ->assertJsonMissingPath('data.challenge_token')
            ->assertJsonMissingPath('access_token');

        $link = null;
        Mail::assertSent(AdminTwoFactorActivationMail::class, function (AdminTwoFactorActivationMail $mail) use ($admin, &$link) {
            $link = $mail->activationUrl;

            return $mail->hasTo($admin->email);
        });
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['activation_2fa'] ?? null);

        // Le lien reçu ouvre bien l'enrôlement.
        $this->postJson('/api/auth/two-factor/setup', ['challenge_token' => $query['activation_2fa']])
            ->assertOk()
            ->assertJsonStructure(['data' => ['secret']]);
    }

    #[Test]
    public function the_admin_user_list_never_carries_niss_or_iban(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true, 'status' => 'active']);
        User::factory()->create([
            'role' => User::ROLE_TEACHER,
            'niss' => '85073003328',
            'bank_account_number' => 'BE68539007547034',
        ]);
        Sanctum::actingAs($admin);
        config(['bookyourcoach.auth.two_factor_enforced' => false]);

        $response = $this->getJson('/api/admin/users?per_page=100')->assertOk();
        $body = $response->getContent();
        $this->assertStringNotContainsString('85073003328', $body);
        $this->assertStringNotContainsString('BE68539007547034', $body);
    }

    #[Test]
    public function the_platform_logo_cannot_be_an_svg(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true, 'status' => 'active']);
        Sanctum::actingAs($admin);
        config(['bookyourcoach.auth.two_factor_enforced' => false]);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->postJson('/api/admin/clubs/upload-logo', ['logo' => $svg])->assertStatus(422);
        $this->assertDatabaseMissing('app_settings', ['key' => 'logo_url']);
    }
}
