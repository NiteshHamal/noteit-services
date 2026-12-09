<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_liveness_probe_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_readiness_probe_checks_database_and_cache(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonStructure(['status', 'app', 'environment', 'time', 'checks' => ['database' => ['latency_ms'], 'cache' => ['latency_ms']]]);
    }
}
