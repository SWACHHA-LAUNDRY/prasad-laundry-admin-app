<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke()
    {
        $dbOk = false;
        $dbError = null;

        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            $dbOk = true;
        } catch (Throwable $e) {
            $dbError = 'Database connection failed';
        }

        return response()->json([
            'ok' => $dbOk,
            'service' => 'swachha-api',
            'app' => config('app.name'),
            'env' => config('app.env'),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'database' => [
                'connected' => $dbOk,
                'driver' => config('database.default'),
                'error' => $dbError,
            ],
            'time' => now()->toIso8601String(),
        ], $dbOk ? 200 : 503);
    }
}
