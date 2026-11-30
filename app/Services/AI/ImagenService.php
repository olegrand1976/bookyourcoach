<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Génération d'images sur Vertex AI UE (modèle Gemini image, generateContent avec responseModalities IMAGE).
 * Imagen (:predict) est arrêté par Google et n'est pas servi dans la multirégion « eu » : il n'est plus appelé.
 */
class ImagenService
{
    protected VertexAiClient $vertex;

    public function __construct(
        protected AiConfigService $aiConfig,
        ?VertexAiClient $vertex = null
    ) {
        $this->vertex = $vertex ?? app(VertexAiClient::class);
    }

    /**
     * Génère une image à partir d'un prompt. Essaie les modèles dans l'ordre (fallback).
     * Retourne le chemin relatif stocké (storage) ou null en cas d'échec.
     */
    public function generateImage(string $prompt, array $options = []): ?string
    {
        $subDir = $options['subDir'] ?? 'social-posts';

        foreach ($this->aiConfig->getImageModels() as $model) {
            $result = $this->callGenerateImage($model, $prompt, $options['fonction'] ?? 'image_reseaux_sociaux');
            if ($result !== null) {
                return $this->storeImage($result, $subDir);
            }
            Log::warning('ImagenService: model failed', ['model' => $model, 'error' => $this->vertex->lastError()]);
        }

        return null;
    }

    /**
     * Appel Vertex generateContent d'un modèle image : renvoie l'image en base64 ou null.
     */
    protected function callGenerateImage(string $model, string $prompt, string $fonction): ?string
    {
        $data = $this->vertex->generateContent($model, [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'candidateCount' => 1,
            ],
        ], $fonction, 60);

        return $data === null ? null : $this->extractImageBase64($data);
    }

    /**
     * Extrait le base64 de la première image (parts[].inlineData) de la réponse.
     */
    protected function extractImageBase64(array $data): ?string
    {
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if (is_array($inline) && ! empty($inline['data'])) {
                return $inline['data'];
            }
        }
        Log::warning('ImagenService: réponse Vertex sans image', [
            'finishReason' => $data['candidates'][0]['finishReason'] ?? null,
        ]);

        return null;
    }

    /**
     * Stocke l'image base64 sur disque public et retourne le chemin relatif.
     */
    protected function storeImage(string $base64, string $subDir): string
    {
        $disk = Storage::disk('public');
        $filename = uniqid('img_', true) . '.png';
        $path = "{$subDir}/{$filename}";
        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            throw new \InvalidArgumentException('Invalid base64 image data');
        }
        $disk->put($path, $decoded);
        return $path;
    }

    public function isAvailable(): bool
    {
        return $this->vertex->isEnabled();
    }
}
