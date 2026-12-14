<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_ok_when_database_is_reachable(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.app', config('app.name'))
            ->assertJsonPath('data.checks.database', 'ok')
            ->assertJsonStructure([
                'data' => ['status', 'app', 'version', 'environment', 'checks' => ['database'], 'time'],
            ]);
    }

    public function test_health_endpoint_reports_degraded_without_leaking_details_when_database_is_down(): void
    {
        config(['database.connections.unreachable' => array_merge(
            config('database.connections.pgsql'),
            ['host' => '127.0.0.1', 'port' => 1],
        )]);
        config(['database.default' => 'unreachable']);
        DB::purge('unreachable');

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database', 'unavailable');

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }
}
