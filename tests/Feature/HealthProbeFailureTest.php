<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Kept apart from HealthProbeTest: it points the app at a broken database, so it must not
 * use RefreshDatabase (which would try to roll back on that connection).
 */
class HealthProbeFailureTest extends TestCase
{
    public function test_readiness_probe_returns_503_when_the_database_is_down(): void
    {
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/noteit.sqlite'],
            'database.default' => 'broken',
        ]);

        $this->getJson('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database.status', 'fail')
            ->assertJsonPath('checks.cache.status', 'ok');

        $this->get('/up')->assertOk(); // liveness does not depend on the database
    }
}
