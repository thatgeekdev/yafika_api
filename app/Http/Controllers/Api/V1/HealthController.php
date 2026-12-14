<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Public liveness/readiness probe used by the mobile apps (diagnostics screen),
 * uptime monitoring and deploy smoke tests. It never exposes error details.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $databaseOk = $this->databaseIsReachable();

        return response()->json([
            'data' => [
                'status' => $databaseOk ? 'ok' : 'degraded',
                'app' => config('app.name'),
                'version' => config('app.version'),
                'environment' => app()->environment(),
                'checks' => [
                    'database' => $databaseOk ? 'ok' : 'unavailable',
                ],
                'time' => now()->toIso8601String(),
            ],
        ], $databaseOk ? 200 : 503);
    }

    private function databaseIsReachable(): bool
    {
        try {
            DB::connection()->select('select 1');

            return true;
        } catch (Throwable $e) {
            Log::warning('Health check: database unreachable.', ['exception' => $e::class]);

            return false;
        }
    }
}
