<?php

namespace App\Services\Security;

use App\Services\ClientIpResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Une ligne JSON par événement d'authentification, lue par la sentinelle de bordure
 * (Cloud Logging : jsonPayload.securite.*). Jamais de mot de passe, de jeton ni
 * d'adresse e-mail en clair : l'identifiant visé est haché (sha256 tronqué).
 */
class SecurityEventLogger
{
    public const AUTH_ECHEC = 'auth_echec';
    public const AUTH_OK = 'auth_ok';
    public const VERROUILLAGE = 'verrouillage';
    public const MDP_OUBLIE = 'mdp_oublie';
    public const MDP_REINITIALISE = 'mdp_reinitialise';
    public const DEUXFA_ECHEC = '2fa_echec';
    public const INSCRIPTION = 'inscription';

    public function __construct(private readonly ClientIpResolver $clientIp) {}

    public static function hashIdentifier(?string $identifier): ?string
    {
        $normalise = strtolower(trim((string) $identifier));

        return $normalise === '' ? null : substr(hash('sha256', $normalise), 0, 16);
    }

    /**
     * @param  array<string, scalar|null>  $extra
     */
    public function log(Request $request, string $evenement, ?string $identifier, ?string $role = null, array $extra = []): void
    {
        $securite = array_filter(array_merge([
            'evenement' => $evenement,
            'appli' => (string) config('securite.appli', 'bookyourcoach'),
            'ip' => $this->clientIp->resolve($request) ?? $request->ip(),
            'identifiant' => self::hashIdentifier($identifier),
            'role' => $role,
            'chemin' => '/' . ltrim($request->path(), '/'),
        ], $extra), static fn ($v) => $v !== null && $v !== '');

        $ligne = [
            'severity' => in_array($evenement, [self::AUTH_OK, self::INSCRIPTION, self::MDP_REINITIALISE], true) ? 'INFO' : 'WARNING',
            'message' => 'securite ' . $evenement,
            'securite' => $securite,
        ];

        try {
            $flux = (string) config('securite.journal', 'php://stderr');
            $json = json_encode($ligne, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($flux === 'log') {
                Log::info($ligne['message'], ['securite' => $securite]);
            } else {
                file_put_contents($flux, $json . PHP_EOL, FILE_APPEND);
            }
        } catch (\Throwable $e) {
            // Le journal ne doit jamais empêcher une connexion.
            Log::warning('Journal sécurité : écriture impossible', ['exception' => $e->getMessage()]);
        }
    }
}
