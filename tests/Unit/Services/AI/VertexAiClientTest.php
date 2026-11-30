<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\GeminiService;
use App\Services\AI\ImagenService;
use App\Services\AI\VertexAccessTokenProvider;
use App\Services\AI\VertexAiClient;
use App\Services\AI\VertexConfigurationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VertexAiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.vertex.enabled' => true,
            'services.vertex.project' => 'projet-test',
            'services.vertex.location' => 'eu',
            'services.gemini.model' => 'gemini-test-flash',
            'services.gemini.image_models' => ['gemini-test-image'],
            'app.env' => 'production',
        ]);

        // Jeton ADC simulé : aucun appel au serveur de métadonnées.
        $this->app->instance(VertexAccessTokenProvider::class, new class extends VertexAccessTokenProvider
        {
            public function token(): string
            {
                return 'jeton-adc-test';
            }
        });
    }

    public function test_generate_content_calls_vertex_eu_with_bearer_and_labels_without_key(): void
    {
        Http::fake([
            '*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Bonjour']]]]]]),
        ]);

        $text = app(GeminiService::class)->generateContent('Salut', ['fonction' => 'reseaux_sociaux']);

        $this->assertSame('Bonjour', $text);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://aiplatform.eu.rep.googleapis.com/v1/projects/projet-test/locations/eu/publishers/google/models/gemini-test-flash:generateContent'
                && $request->hasHeader('Authorization', 'Bearer jeton-adc-test')
                && ! str_contains($request->url(), 'key=')
                && ! $request->hasHeader('x-goog-api-key')
                && $request['labels'] === ['app' => 'bookyourcoach', 'env' => 'prod', 'fonction' => 'reseaux_sociaux'];
        });
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage'));
    }

    public function test_regional_eu_location_uses_regional_endpoint(): void
    {
        config(['services.vertex.location' => 'europe-west1']);

        $this->assertSame(
            'https://europe-west1-aiplatform.googleapis.com/v1/projects/projet-test/locations/europe-west1/publishers/google/models',
            app(VertexAiClient::class)->modelsBaseUrl()
        );
    }

    public function test_non_eu_location_is_refused(): void
    {
        foreach (['us-central1', 'global', 'europe-west2', 'europe-west6'] as $location) {
            config(['services.vertex.location' => $location]);
            try {
                app(VertexAiClient::class)->modelsBaseUrl();
                $this->fail("location {$location} acceptée");
            } catch (VertexConfigurationException $e) {
                $this->assertStringContainsString($location, $e->getMessage());
            }
        }
    }

    public function test_non_eu_location_makes_gemini_unavailable_and_sends_nothing(): void
    {
        Http::fake();
        config(['services.vertex.location' => 'us-central1']);

        $gemini = app(GeminiService::class);
        $this->assertFalse($gemini->isAvailable());
        $this->assertNull($gemini->generateContent('Salut'));
        Http::assertNothingSent();
    }

    public function test_generativelanguage_endpoint_is_refused(): void
    {
        $this->expectException(VertexConfigurationException::class);
        VertexAiClient::assertVertexEuEndpoint('https://generativelanguage.googleapis.com/v1beta/models/x:generateContent');
    }

    public function test_env_label_is_never_guessed_prod(): void
    {
        $this->assertSame('prod', VertexAiClient::envLabel('production'));
        $this->assertSame('staging', VertexAiClient::envLabel('staging'));
        $this->assertSame('inconnu', VertexAiClient::envLabel('local'));
        $this->assertSame('inconnu', VertexAiClient::envLabel(''));
        $this->assertSame('inconnu', VertexAiClient::envLabel(null));

        config(['app.env' => 'testing']);
        $this->assertSame('inconnu', app(VertexAiClient::class)->labels()['env']);
    }

    public function test_fonction_label_is_sanitized(): void
    {
        $labels = app(VertexAiClient::class)->labels('Analyse availability.prediction!'.str_repeat('x', 80));

        $this->assertMatchesRegularExpression('/^[a-z0-9_-]{1,63}$/', $labels['fonction']);
    }

    public function test_vertex_error_returns_null_and_logs_vertex_code(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED', 'message' => 'aiplatform.endpoints.predict denied']], 403),
        ]);
        Log::spy();

        $gemini = app(GeminiService::class);
        $this->assertNull($gemini->generateContent('Salut'));
        $this->assertSame(403, $gemini->lastError()['status']);
        $this->assertSame('PERMISSION_DENIED', $gemini->lastError()['code']);
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context) => str_contains($message, '403 PERMISSION_DENIED')
                && $context['vertex_status'] === 'PERMISSION_DENIED'
        );
    }

    public function test_disabled_vertex_sends_nothing(): void
    {
        Http::fake();
        config(['services.vertex.enabled' => false]);

        $gemini = app(GeminiService::class);
        $this->assertFalse($gemini->isAvailable());
        $this->assertNull($gemini->generateContent('Salut'));
        Http::assertNothingSent();
    }

    public function test_image_generation_uses_vertex_generate_content_with_labels(): void
    {
        Storage::fake('public');
        Http::fake([
            '*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('png')]],
            ]]]]]),
        ]);

        $path = app(ImagenService::class)->generateImage('Un poney');

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://aiplatform.eu.rep.googleapis.com/v1/projects/projet-test/locations/eu/publishers/google/models/gemini-test-image:generateContent')
                && $request->hasHeader('Authorization', 'Bearer jeton-adc-test')
                && $request['generationConfig']['responseModalities'] === ['IMAGE']
                && $request['labels']['fonction'] === 'image_reseaux_sociaux'
                && $request['labels']['app'] === 'bookyourcoach';
        });
    }

    public function test_diagnostic_command_pings_with_diagnostic_label(): void
    {
        Http::fake([
            '*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'p']]]]]]),
        ]);

        $this->artisan('ia:diagnostic', ['--json' => true])->assertExitCode(0);

        Http::assertSent(fn (Request $request) => $request['labels']['fonction'] === 'diagnostic'
            && $request['generationConfig']['maxOutputTokens'] === 1);
    }
}
