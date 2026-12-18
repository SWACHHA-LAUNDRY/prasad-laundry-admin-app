<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HealthController extends Controller
{
    public function __invoke()
    {
        $dbOk = false;
        $dbError = null;
        $migrationsTable = false;

        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            $dbOk = true;
            $migrationsTable = Schema::hasTable('migrations');
        } catch (Throwable $e) {
            $dbError = 'Database connection failed';
        }

        return response()->json([
            'ok' => $dbOk && $migrationsTable,
            'service' => 'swachha-api',
            'app' => config('app.name'),
            'env' => config('app.env'),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'database' => [
                'connected' => $dbOk,
                'driver' => config('database.default'),
                'tables_ready' => $migrationsTable,
                'error' => $dbError,
            ],
            'install_hint' => ($dbOk && ! $migrationsTable)
                ? 'Open /install (with INSTALL_TOKEN) or Admin → Server health after first login setup.'
                : null,
            'time' => now()->toIso8601String(),
        ], ($dbOk && $migrationsTable) ? 200 : 503);
    }
}
