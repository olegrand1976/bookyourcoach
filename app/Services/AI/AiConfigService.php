<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;

class AiConfigService
{
    /**
     * Liste des modèles texte par ordre de préférence (Stratégie > Rapidité).
     */
    public function getTextModels(): array
    {
        return config('services.gemini.text_models', [
            config('services.gemini.model', 'gemini-4-hydrogen'),
        ]);
    }

    /**
     * Liste des modèles image par ordre de préférence (Gemini image servi sur Vertex AI « eu » ;
     * Imagen est arrêté et absent du catalogue UE).
     */
    public function getImageModels(): array
    {
        return config('services.gemini.image_models', [
            'gemini-3.1-flash-image',
        ]);
    }

    /**
     * Premier modèle texte (par défaut).
     */
    public function getDefaultTextModel(): string
    {
        $models = $this->getTextModels();

        return $models[0] ?? config('services.gemini.model', 'gemini-4-hydrogen');
    }

    /**
     * Premier modèle image (par défaut).
     */
    public function getDefaultImageModel(): string
    {
        $models = $this->getImageModels();

        return $models[0] ?? 'gemini-3.1-flash-image';
    }

    /**
     * Retourne un modèle texte qui répond (test léger), sinon null.
     */
    public function getWorkingTextModel(GeminiService $gemini): ?string
    {
        foreach ($this->getTextModels() as $model) {
            $response = $gemini->generateContent('Réponds par OK.', ['model' => $model, 'maxTokens' => 10, 'fonction' => 'choix_modele']);
            if ($response !== null && trim($response) !== '') {
                return $model;
            }
            Log::warning('AiConfigService: text model failed', ['model' => $model]);
        }

        return null;
    }
}
