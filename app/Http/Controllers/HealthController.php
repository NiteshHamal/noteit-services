<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Readiness probe (GET /health): can the app reach its database and cache?
 * 200 when every check passes, 503 otherwise. Liveness is Laravel's built-in GET /up.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function () {
                $key = 'health:'.Str::random(10);
                Cache::put($key, 'ok', 10);
                if (Cache::pull($key) !== 'ok') {
                    throw new RuntimeException('Cache round trip failed');
                }
            }),
        ];

        $healthy = collect($checks)->every(fn (array $c) => $c['status'] === 'ok');

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'environment' => app()->environment(),
            'time' => now()->toIso8601ZuluString(),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    /** @return array{status: 'ok'|'fail', latency_ms: float, error?: string} */
    private function check(callable $probe): array
    {
        $started = hrtime(true);

        try {
            $probe();

            return ['status' => 'ok', 'latency_ms' => $this->since($started)];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'fail', 'latency_ms' => $this->since($started), 'error' => class_basename($e)];
        }
    }

    private function since(int $started): float
    {
        return round((hrtime(true) - $started) / 1e6, 2);
    }
}
