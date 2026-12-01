<?php

namespace App\Services\AI;

use Google\Auth\ApplicationDefaultCredentials;
use Illuminate\Support\Facades\Cache;

/**
 * Jeton OAuth2 du compte de service d'exécution (Application Default Credentials, google/auth déjà présent
 * via google/apiclient). Sur Cloud Run : serveur de métadonnées ; en local : `gcloud auth application-default login`.
 *
 * Cache : mémoire du processus puis magasin local « file » (jamais Redis partagé), jusqu'à 60 s avant l'expiration.
 */
class VertexAccessTokenProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    protected const CACHE_KEY = 'vertex_ai_access_token';

    /** @var array{token: string, expires_at: int}|null */
    protected static ?array $memo = null;

    public function token(): string
    {
        $now = time();
        if (self::$memo !== null && self::$memo['expires_at'] > $now + 60) {
            return self::$memo['token'];
        }

        $store = Cache::store((string) config('services.vertex.token_cache_store', 'file'));
        $cached = $store->get(self::CACHE_KEY);
        if (is_array($cached) && ($cached['expires_at'] ?? 0) > $now + 60 && ! empty($cached['token'])) {
            self::$memo = $cached;

            return $cached['token'];
        }

        $fetched = $this->fetch();
        $token = (string) ($fetched['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('Jeton ADC vide : compte de service ou identifiants par défaut absents.');
        }
        $expiresAt = isset($fetched['expires_at'])
            ? (int) $fetched['expires_at']
            : $now + (int) ($fetched['expires_in'] ?? 300);

        self::$memo = ['token' => $token, 'expires_at' => $expiresAt];
        $ttl = $expiresAt - $now - 60;
        if ($ttl > 0) {
            $store->put(self::CACHE_KEY, self::$memo, $ttl);
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetch(): array
    {
        return ApplicationDefaultCredentials::getCredentials(self::SCOPE)->fetchAuthToken();
    }

    public static function forget(): void
    {
        self::$memo = null;
    }
}
