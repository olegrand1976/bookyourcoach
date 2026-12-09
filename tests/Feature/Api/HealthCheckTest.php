<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    /**
     * Test du health check endpoint
     */
    public function test_health_check_returns_ok()
    {
        // Act
        $response = $this->getJson('/api/health');

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'timestamp',
            ])
            ->assertJson([
                'status' => 'ok',
            ]);
    }

    /**
     * Le health check expose la version (fichier VERSION) et le commit court du déploiement
     */
    public function test_health_check_returns_version_and_commit()
    {
        $expectedVersion = trim((string) file_get_contents(base_path('VERSION')));
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $expectedVersion);

        config(['app.commit' => 'abc1234']);

        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'version' => $expectedVersion,
                'commit' => 'abc1234',
            ]);
    }

    /**
     * Sans commit connu (poste de développement), la clé reste présente et vaut null
     */
    public function test_health_check_commit_is_null_when_unknown()
    {
        config(['app.commit' => null]);

        $this->getJson('/api/health')
            ->assertStatus(200)
            ->assertJsonStructure(['status', 'timestamp', 'version', 'commit'])
            ->assertJsonPath('commit', null);
    }

    /**
     * Test que le health check est accessible sans authentification
     */
    public function test_health_check_is_public()
    {
        // Act - Pas d'authentification
        $response = $this->getJson('/api/health');

        // Assert
        $response->assertStatus(200);
    }
}
