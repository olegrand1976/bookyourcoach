<?php

namespace App\Console\Commands;

use App\Services\AI\VertexAiClient;
use Illuminate\Console\Command;

/**
 * Diagnostic IA (Vertex AI UE, jeton ADC) : un generateContent d'un jeton, étiquette fonction=diagnostic.
 * N'écrit rien ; affiche {transport, location, modèle, ok, latence, code d'erreur}. Remplace scripts/test_gemini_api.php.
 */
class IaDiagnosticCommand extends Command
{
    protected $signature = 'ia:diagnostic
                            {--model= : Modèle à tester (défaut : services.gemini.model)}
                            {--json : Sortie JSON sur une ligne}';

    protected $description = 'Teste l\'appel Gemini sur Vertex AI UE (ping d\'un jeton, sans clé, sans écriture).';

    public function handle(VertexAiClient $vertex): int
    {
        $model = (string) ($this->option('model') ?: config('services.gemini.model'));
        $started = microtime(true);
        $data = $vertex->generateContent($model, [
            'contents' => [['role' => 'user', 'parts' => [['text' => 'ping']]]],
            'generationConfig' => ['maxOutputTokens' => 1, 'temperature' => 0],
        ], 'diagnostic', 20);
        $latencyMs = (int) round((microtime(true) - $started) * 1000);
        $error = $vertex->lastError();

        $result = [
            'transport' => 'vertex-ai (ADC, sans clé)',
            'projet' => $vertex->project(),
            'location' => $vertex->location(),
            'modele' => $model,
            'etiquettes' => $vertex->labels('diagnostic'),
            'ok' => $data !== null,
            'latence_ms' => $latencyMs,
            'code_erreur' => $error === null ? null : trim(($error['status'] ?? '').' '.$error['code']),
            'message_erreur' => $error['message'] ?? null,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($result as $key => $value) {
                $this->line(str_pad($key, 15).': '.(is_scalar($value) || $value === null
                    ? var_export($value, true)
                    : json_encode($value, JSON_UNESCAPED_UNICODE)));
            }
        }

        return $data !== null ? self::SUCCESS : self::FAILURE;
    }
}
