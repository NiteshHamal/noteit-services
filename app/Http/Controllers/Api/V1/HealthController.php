<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Public health probe. Used by Azure (health check / monitoring) to see whether the service
 * and its database are reachable.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $database = 'up';
        } catch (Throwable) {
            $database = 'down';
        }

        return response()->json([
            'status' => $database === 'up' ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'environment' => config('app.env'),
            'database' => $database,
            'time' => now()->toIso8601String(),
        ], $database === 'up' ? 200 : 503);
    }
}
