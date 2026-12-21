<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\Antirobot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Défi anti-robot (ALTCHA auto-hébergé, infra/securite/durcissement/08-captcha.md) : défi servi, solution vérifiée,
 * observation sans blocage, blocage seulement en enforce, rien sans clé.
 */
class AntirobotTest extends TestCase
{
    use RefreshDatabase;

    private function mode(string $mode, string $cle = 'cle-de-test-anti-robot-32-octets-au-moins'): void
    {
        config(['services.antirobot.key' => $cle, 'services.antirobot.mode' => $mode]);
    }

    private function resoudre(array $d): string
    {
        for ($n = 0; $n <= $d['maxnumber']; $n++) {
            if (hash('sha256', $d['salt'].$n) === $d['challenge']) {
                return base64_encode(json_encode(['algorithm' => $d['algorithm'], 'challenge' => $d['challenge'],
                    'number' => $n, 'salt' => $d['salt'], 'signature' => $d['signature']]));
            }
        }
        $this->fail('défi sans solution');
    }

    #[Test]
    public function sans_cle_le_defi_est_coupe(): void
    {
        $this->mode('enforce', '');
        $this->get('/api/auth/defi')->assertNoContent();
        $this->assertNotSame(403, $this->postJson('/api/auth/forgot-password', ['email' => 'x@exemple.test'])->status());
    }

    #[Test]
    public function observation_journalise_sans_bloquer(): void
    {
        $this->mode('observe');
        $this->get('/api/auth/defi')->assertOk()->assertJsonStructure(['algorithm', 'challenge', 'maxnumber', 'salt', 'signature']);
        $r = $this->postJson('/api/auth/forgot-password', ['email' => 'x@exemple.test']);
        $this->assertNotSame(403, $r->status());
    }

    #[Test]
    public function enforce_bloque_sans_solution_et_accepte_une_solution_valide_une_fois(): void
    {
        $this->mode('enforce');
        $this->postJson('/api/auth/forgot-password', ['email' => 'x@exemple.test'])->assertStatus(403)->assertJson(['error' => 'antirobot']);
        $solution = $this->resoudre(Antirobot::nouveauDefi(2000));
        $ok = $this->withHeader('X-Antirobot', $solution)->postJson('/api/auth/forgot-password', ['email' => 'x@exemple.test']);
        $this->assertNotSame(403, $ok->status());
        $rejoue = $this->withHeader('X-Antirobot', $solution)->postJson('/api/auth/forgot-password', ['email' => 'x@exemple.test']);
        $this->assertSame(403, $rejoue->status());
    }

    #[Test]
    public function verification_des_cas_limites(): void
    {
        $cle = str_repeat('k', 32);
        $vus = [];
        $deja = function ($k) use (&$vus) { if (isset($vus[$k])) { return true; } $vus[$k] = 1; return false; };
        $this->assertSame('absent', Antirobot::verifier('', $deja, $cle));
        $this->assertSame('invalide', Antirobot::verifier('%%', $deja, $cle));
        $sel = '00ff'; // sans « ?expires= » : invalide, jamais une erreur
        $c = hash('sha256', $sel.'1');
        $brut = base64_encode(json_encode(['algorithm' => 'SHA-256', 'challenge' => $c, 'number' => 1, 'salt' => $sel, 'signature' => hash_hmac('sha256', $c, $cle)]));
        $this->assertSame('invalide', Antirobot::verifier($brut, $deja, $cle));
        $this->assertSame('expire', Antirobot::verifier($this->resoudre(Antirobot::nouveauDefi(500, 1, $cle)), $deja, $cle, 500, time() + 100));
    }
}
