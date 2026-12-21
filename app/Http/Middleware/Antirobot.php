<?php
// Défi anti-robot LL-IT (protocole ALTCHA, auto-hébergé) : même contrat que Lessons Studio
// (internal/platform/antirobot ; infra/securite/durcissement/08-captcha.md). Route GET /api/auth/defi →
// Antirobot::nouveauDefi() ; middleware sur les POST de connexion, inscription et mot de passe oublié.
// Modes (config services.antirobot) : off, observe (journal seulement), enforce (403). Sans clé : off.
// Défis à usage unique : Cache::add.

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Antirobot
{
    public static function cle(): string
    {
        // config/services.php : 'antirobot' => ['key' => env('ANTIROBOT_HMAC_KEY'), 'mode' => env('ANTIROBOT_MODE', 'observe')]
        // (jamais env() ici : null quand la configuration est mise en cache).
        $c = (string) (function_exists('config') ? config('services.antirobot.key', '') : getenv('ANTIROBOT_HMAC_KEY'));
        return strlen($c) >= 32 ? $c : '';
    }

    public static function mode(): string
    {
        if (self::cle() === '') {
            return 'off';
        }
        $m = strtolower(trim((string) (function_exists('config') ? config('services.antirobot.mode', 'observe') : getenv('ANTIROBOT_MODE')))) ?: 'observe';
        return in_array($m, ['off', 'observe', 'enforce'], true) ? $m : 'observe';
    }

    public static function nouveauDefi(int $max = 50000, int $duree = 600, ?string $cle = null): array
    {
        $cle ??= self::cle();
        $sel = bin2hex(random_bytes(12)).'?expires='.(time() + $duree);
        $defi = hash('sha256', $sel.random_int(0, $max));
        return ['algorithm' => 'SHA-256', 'challenge' => $defi, 'maxnumber' => $max, 'salt' => $sel,
            'signature' => hash_hmac('sha256', $defi, $cle)];
    }

    /** ok | absent | invalide | expire | rejoue ; $dejaVu(clé, ttl) renvoie true si la clé existait. */
    public static function verifier(?string $brut, callable $dejaVu, ?string $cle = null, int $max = 50000, ?int $maintenant = null): string
    {
        $cle ??= self::cle();
        $brut = trim((string) $brut);
        if ($brut === '') {
            return 'absent';
        }
        $js = base64_decode($brut, true);
        $p = $js === false ? null : json_decode($js, true);
        if (! is_array($p) || ($p['algorithm'] ?? '') !== 'SHA-256' || ! is_int($p['number'] ?? null)
            || $p['number'] < 0 || $p['number'] > $max || ! is_string($p['challenge'] ?? null)
            || ! is_string($p['salt'] ?? null) || ! is_string($p['signature'] ?? null)) {
            return 'invalide';
        }
        if (! hash_equals(hash_hmac('sha256', $p['challenge'], $cle), $p['signature'])
            || hash('sha256', $p['salt'].$p['number']) !== $p['challenge']) {
            return 'invalide';
        }
        $parts = explode('?', $p['salt'], 2);
        parse_str($parts[1] ?? '', $q);
        $exp = (int) ($q['expires'] ?? 0);
        $t = $maintenant ?? time();
        if ($exp === 0) {
            return 'invalide';
        }
        if ($t > $exp) {
            return 'expire';
        }
        try {
            if ($dejaVu('antirobot:'.$p['challenge'], $exp - $t + 60)) {
                return 'rejoue';
            }
        } catch (\Throwable $e) {
            Log::warning('antirobot: cache des défis indisponible', ['erreur' => $e->getMessage()]);
        }
        return 'ok';
    }

    public function handle(Request $request, Closure $next)
    {
        $mode = self::mode();
        if ($mode === 'off' || ! $request->isMethod('post')) {
            return $next($request);
        }
        $r = self::verifier($request->header('X-Antirobot'), fn ($k, $ttl) => ! Cache::add($k, 1, $ttl));
        $bloque = $mode === 'enforce' && $r !== 'ok';
        Log::info('antirobot', ['mode' => $mode, 'route' => $request->path(), 'resultat' => $r, 'bloque' => $bloque,
            'ip' => substr(hash('sha256', 'ip:'.$request->ip()), 0, 12)]);
        if ($bloque) {
            return response()->json(['error' => 'antirobot'], 403);
        }
        return $next($request);
    }
}
