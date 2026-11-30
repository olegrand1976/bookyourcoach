<?php

namespace App\Services\AI;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Transport Vertex AI dans l'UE, authentifié par le compte de service d'exécution (ADC), sans clé API.
 *
 * - Point d'accès : multirégion « eu » (aiplatform.eu.rep.googleapis.com) ou une région Vertex AI de l'UE
 *   (<région>-aiplatform.googleapis.com). Toute autre location, et l'API generativelanguage, sont refusées.
 * - Chaque requête porte les étiquettes {app, env, fonction} (export de facturation BigQuery).
 * - Les erreurs restent silencieuses pour les appelants (null), mais sont journalisées avec le code Vertex.
 */
class VertexAiClient
{
    public const EU_MULTIREGION = 'eu';

    /** Régions Vertex AI situées dans l'UE (europe-west2 Londres et europe-west6 Zurich exclues : hors UE). */
    public const EU_REGIONS = [
        'europe-west1', 'europe-west3', 'europe-west4', 'europe-west8', 'europe-west9', 'europe-west10',
        'europe-west12', 'europe-north1', 'europe-north2', 'europe-central2', 'europe-southwest1',
    ];

    public const APP_LABEL = 'bookyourcoach';

    /** Dernière erreur (code HTTP et statut Vertex) : utile au diagnostic. */
    protected ?array $lastError = null;

    public function __construct(
        protected VertexAccessTokenProvider $tokens
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) config('services.vertex.enabled', true);
    }

    public function project(): string
    {
        return (string) config('services.vertex.project', 'premedica-prod-2025');
    }

    public function location(): string
    {
        return (string) config('services.vertex.location', self::EU_MULTIREGION);
    }

    /**
     * Garde-fou UE : lève une exception si la location n'est pas « eu » ou une région de l'UE.
     */
    public static function assertEuLocation(string $location): void
    {
        if ($location !== self::EU_MULTIREGION && ! in_array($location, self::EU_REGIONS, true)) {
            throw new VertexConfigurationException(
                "Location Vertex AI « {$location} » refusée : seule la multirégion « eu » ou une région de l'UE est permise."
            );
        }
    }

    /**
     * Garde-fou : refuse tout point d'accès qui n'est pas Vertex AI dans l'UE (generativelanguage notamment).
     */
    public static function assertVertexEuEndpoint(string $url): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $scheme = (string) parse_url($url, PHP_URL_SCHEME);
        $regional = str_ends_with($host, '-aiplatform.googleapis.com')
            && in_array(substr($host, 0, -strlen('-aiplatform.googleapis.com')), self::EU_REGIONS, true);
        $ok = $scheme === 'https' && ($host === 'aiplatform.eu.rep.googleapis.com' || $regional);
        if (! $ok) {
            throw new VertexConfigurationException("Point d'accès IA refusé (Vertex AI UE exigé) : {$host}");
        }
    }

    /**
     * URL de base des modèles Google pour le projet et la location configurés.
     */
    public function modelsBaseUrl(): string
    {
        $location = $this->location();
        self::assertEuLocation($location);
        $project = $this->project();
        if ($project === '') {
            throw new VertexConfigurationException('GOOGLE_CLOUD_PROJECT vide : projet Vertex AI inconnu.');
        }
        $host = $location === self::EU_MULTIREGION
            ? 'aiplatform.eu.rep.googleapis.com'
            : "{$location}-aiplatform.googleapis.com";

        $url = "https://{$host}/v1/projects/".rawurlencode($project)."/locations/{$location}/publishers/google/models";
        self::assertVertexEuEndpoint($url);

        return $url;
    }

    /**
     * Environnement pour l'étiquette env : jamais deviné « prod ».
     */
    public static function envLabel(?string $appEnv): string
    {
        return match (strtolower(trim((string) $appEnv))) {
            'production', 'prod' => 'prod',
            'staging' => 'staging',
            default => 'inconnu',
        };
    }

    /**
     * Étiquettes de requête : {app, env, fonction?}. fonction : [a-z0-9_-], 63 caractères au plus.
     *
     * @return array<string, string>
     */
    public function labels(?string $fonction = null): array
    {
        $labels = [
            'app' => self::APP_LABEL,
            'env' => self::envLabel((string) config('app.env')),
        ];
        if ($fonction !== null) {
            $f = substr(preg_replace('/[^a-z0-9_-]/', '_', strtolower($fonction)), 0, 63);
            if ($f !== '') {
                $labels['fonction'] = $f;
            }
        }

        return $labels;
    }

    /**
     * Appel generateContent. Renvoie la réponse décodée, ou null (erreur journalisée, détail dans lastError()).
     *
     * @param  array<string, mixed>  $body  corps generateContent sans étiquettes
     * @return array<string, mixed>|null
     */
    public function generateContent(string $model, array $body, ?string $fonction = null, int $timeout = 30): ?array
    {
        $this->lastError = null;
        if (! $this->isEnabled()) {
            $this->lastError = ['status' => null, 'code' => 'VERTEX_DISABLED', 'message' => 'VERTEX_AI_ENABLED=false'];

            return null;
        }

        try {
            $url = $this->modelsBaseUrl().'/'.rawurlencode($model).':generateContent';
            $token = $this->tokens->token();
            $body['labels'] = $this->labels($fonction);

            $response = Http::timeout($timeout)
                ->withToken($token)
                ->acceptJson()
                ->post($url, $body);
        } catch (\Throwable $e) {
            $this->lastError = [
                'status' => null,
                'code' => $e instanceof VertexConfigurationException ? 'CONFIGURATION' : 'TRANSPORT',
                'message' => $e->getMessage(),
            ];
            Log::error('Vertex AI: appel impossible', [
                'model' => $model,
                'fonction' => $fonction,
                'location' => $this->location(),
                'code' => $this->lastError['code'],
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $this->logHttpError($response, $model, $fonction);

        return null;
    }

    /**
     * @return array{status: ?int, code: string, message: string}|null
     */
    public function lastError(): ?array
    {
        return $this->lastError;
    }

    protected function logHttpError(Response $response, string $model, ?string $fonction): void
    {
        $error = $response->json('error');
        $this->lastError = [
            'status' => $response->status(),
            'code' => is_array($error) ? (string) ($error['status'] ?? 'HTTP_'.$response->status()) : 'HTTP_'.$response->status(),
            'message' => mb_substr(is_array($error) ? (string) ($error['message'] ?? '') : $response->body(), 0, 500),
        ];
        Log::error('Vertex AI: erreur '.$this->lastError['status'].' '.$this->lastError['code'], [
            'model' => $model,
            'fonction' => $fonction,
            'location' => $this->location(),
            'project' => $this->project(),
            'http_status' => $this->lastError['status'],
            'vertex_status' => $this->lastError['code'],
            'message' => $this->lastError['message'],
        ]);
    }

    /**
     * Texte de la première réponse candidate.
     *
     * @param  array<string, mixed>|null  $data
     */
    public static function firstText(?array $data): ?string
    {
        if ($data === null) {
            return null;
        }
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                return $part['text'];
            }
        }

        return null;
    }
}
