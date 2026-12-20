<?php

namespace Tests\Feature\Security;

use App\Mail\SecurityAlertMail;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\LoginAttemptRecorder;
use App\Services\Security\AccountLockout;
use App\Services\Security\SecurityEventLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Protection des accès (incident du 19-20/12/2026) : verrou par compte quelle que
 * soit l'IP, journal structuré, alertes au titulaire et au support.
 */
class ProtectionAccesTest extends TestCase
{
    use RefreshDatabase;

    private function eleve(string $email = 'eleve@exemple.test'): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => Hash::make('MotDePasseSolide2026'),
            'role' => 'student',
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    private function essai(string $email, string $password, string $ip)
    {
        return $this->withHeaders(['X-Forwarded-For' => $ip . ', 35.191.0.1'])
            ->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    #[Test]
    public function un_robot_qui_change_d_ip_verrouille_le_compte_vise(): void
    {
        Mail::fake();
        $this->eleve();

        for ($i = 1; $i <= 5; $i++) {
            $this->essai('eleve@exemple.test', 'mauvais', "198.51.100.$i")->assertStatus(401);
        }

        // Bon mot de passe, nouvelle IP : refusé tant que le verrou tient, même message.
        $this->essai('eleve@exemple.test', 'MotDePasseSolide2026', '198.51.100.50')
            ->assertStatus(401)
            ->assertJson(['message' => 'Invalid login details']);

        Mail::assertSent(SecurityAlertMail::class, function (SecurityAlertMail $m) {
            return $m->type === SecurityAlertMail::VERROUILLAGE
                && $m->hasTo('eleve@exemple.test')
                && $m->hasBcc('support@ll-it-sc.be');
        });
    }

    #[Test]
    public function un_compte_inconnu_se_verrouille_pareil_sans_mail(): void
    {
        Mail::fake();
        for ($i = 1; $i <= 6; $i++) {
            $this->essai('personne@exemple.test', 'mauvais', "203.0.113.$i")
                ->assertStatus(401)
                ->assertJson(['message' => 'Invalid login details']);
        }
        $this->assertTrue(app(AccountLockout::class)->estVerrouille('personne@exemple.test'));
        Mail::assertNothingSent();
    }

    #[Test]
    public function le_verrou_double_puis_plafonne(): void
    {
        config(['securite.verrou.duree_minutes' => 15, 'securite.verrou.plafond_minutes' => 40]);
        $verrou = app(AccountLockout::class);
        $req = Request::create('/api/auth/login', 'POST');

        $durees = [];
        foreach ([1, 2, 3] as $_) {
            for ($i = 0; $i < 5; $i++) {
                $verrou->enregistrerEchec($req, 'x@exemple.test');
            }
            $durees[] = $verrou->secondesRestantes('x@exemple.test');
        }
        $this->assertEqualsWithDelta(900, $durees[0], 2);
        $this->assertEqualsWithDelta(1800, $durees[1], 2);
        $this->assertEqualsWithDelta(2400, $durees[2], 2);
    }

    #[Test]
    public function la_reinitialisation_leve_le_verrou_et_revoque_tout(): void
    {
        Mail::fake();
        $user = $this->eleve();
        $user->createToken('auth_token');
        for ($i = 1; $i <= 5; $i++) {
            $this->essai('eleve@exemple.test', 'mauvais', "198.51.100.$i");
        }
        $this->assertTrue(app(AccountLockout::class)->estVerrouille('eleve@exemple.test'));

        $token = Password::createToken($user);
        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => 'eleve@exemple.test',
            'password' => 'NouveauMotDePasse2026!',
            'password_confirmation' => 'NouveauMotDePasse2026!',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertFalse(app(AccountLockout::class)->estVerrouille('eleve@exemple.test'));
        $this->essai('eleve@exemple.test', 'NouveauMotDePasse2026!', '198.51.100.60')->assertOk();
    }

    #[Test]
    public function mot_de_passe_oublie_repond_pareil_pour_tous(): void
    {
        Mail::fake();
        $this->eleve();
        $connu = $this->postJson('/api/auth/forgot-password', ['email' => 'eleve@exemple.test'])->assertOk()->json('message');
        $inconnu = $this->postJson('/api/auth/forgot-password', ['email' => 'inconnu@exemple.test'])->assertOk()->json('message');
        $this->assertSame($connu, $inconnu);
    }

    #[Test]
    public function le_journal_securite_ne_contient_ni_email_ni_mot_de_passe(): void
    {
        $fichier = tempnam(sys_get_temp_dir(), 'securite');
        config(['securite.journal' => $fichier]);
        $this->eleve();

        $this->essai('eleve@exemple.test', 'mauvais-secret', '198.51.100.7')->assertStatus(401);

        $lignes = array_filter(explode(PHP_EOL, (string) file_get_contents($fichier)));
        $this->assertNotEmpty($lignes);
        $evt = json_decode(end($lignes), true);
        $this->assertSame('auth_echec', $evt['securite']['evenement']);
        $this->assertSame('bookyourcoach', $evt['securite']['appli']);
        $this->assertSame('198.51.100.7', $evt['securite']['ip']);
        $this->assertSame(SecurityEventLogger::hashIdentifier('eleve@exemple.test'), $evt['securite']['identifiant']);
        $brut = file_get_contents($fichier);
        $this->assertStringNotContainsString('eleve@exemple.test', $brut);
        $this->assertStringNotContainsString('mauvais-secret', $brut);
        @unlink($fichier);
    }

    #[Test]
    public function un_club_connecte_depuis_une_nouvelle_ip_declenche_une_alerte(): void
    {
        Mail::fake();
        $club = User::factory()->create(['role' => 'club', 'email' => 'club@exemple.test', 'is_active' => true]);
        LoginAttempt::create(['user_id' => $club->id, 'email' => $club->email, 'successful' => true,
            'ip_address' => '198.51.100.1', 'user_agent' => 'Navigateur-A']);
        $recorder = app(LoginAttemptRecorder::class);

        $connue = Request::create('/api/auth/two-factor/challenge', 'POST', [], [], [], [
            'REMOTE_ADDR' => '35.191.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1, 35.191.0.1', 'HTTP_USER_AGENT' => 'Navigateur-A']);
        $recorder->recordSuccess($connue, $club);
        Mail::assertNothingSent();

        $nouvelle = Request::create('/api/auth/two-factor/challenge', 'POST', [], [], [], [
            'REMOTE_ADDR' => '35.191.0.1', 'HTTP_X_FORWARDED_FOR' => '2.27.62.232, 35.191.0.1', 'HTTP_USER_AGENT' => 'Robot']);
        $recorder->recordSuccess($nouvelle, $club);
        $recorder->recordSuccess($nouvelle, $club); // une seule alerte par jour et par accès
        Mail::assertSent(SecurityAlertMail::class, 1);
        Mail::assertSent(SecurityAlertMail::class, fn ($m) => $m->type === SecurityAlertMail::NOUVEL_ACCES
            && $m->hasTo('club@exemple.test') && $m->hasBcc('support@ll-it-sc.be'));
    }
}
