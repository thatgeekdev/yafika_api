<?php

use Illuminate\Support\Facades\DB;

it('reports ok when the database is reachable', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.app', config('app.name'))
        ->assertJsonPath('data.checks.database', 'ok')
        ->assertJsonStructure([
            'data' => ['status', 'app', 'version', 'environment', 'checks' => ['database'], 'time'],
        ]);
});

it('reports degraded without leaking details when the database is down', function () {
    config(['database.connections.unreachable' => array_merge(
        config('database.connections.pgsql'),
        ['host' => '127.0.0.1', 'port' => 1],
    )]);
    config(['database.default' => 'unreachable']);
    DB::purge('unreachable');

    $response = $this->getJson('/api/v1/health');

    // Restore the real connection so RefreshDatabase can roll back cleanly.
    config(['database.default' => 'pgsql']);

    $response->assertStatus(503)
        ->assertJsonPath('data.status', 'degraded')
        ->assertJsonPath('data.checks.database', 'unavailable');

    expect($response->getContent())->not->toContain('SQLSTATE');
});
