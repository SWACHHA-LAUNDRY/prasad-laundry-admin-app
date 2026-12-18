<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Support\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Admin-only server health + safe schema updates (migrate --force only).
 * Never runs migrate:fresh / reset / wipe / db:seed of demo data.
 */
class ServerHealthController extends Controller
{
    public function show()
    {
        return response()->json($this->payload());
    }

    /**
     * Apply pending migrations only. Requires confirm=true.
     */
    public function migrate(Request $request)
    {
        $data = $request->validate([
            'confirm' => 'required|accepted',
        ]);

        $before = $this->migrationReport();

        if (! $before['database_connected']) {
            return response()->json([
                'message' => 'Database is not connected. Fix DB_* in .env first.',
                'health' => $this->payload(),
            ], 503);
        }

        if ($before['pending_count'] === 0) {
            return response()->json([
                'message' => 'No pending table updates. Schema is already up to date.',
                'health' => $this->payload(),
                'output' => '',
            ]);
        }

        try {
            Artisan::call('migrate', ['--force' => true]);
            $output = trim(Artisan::output());

            // Safe defaults only (never truncates / never re-seeds users)
            WebsiteContent::seedDefaults();

            if (! File::exists(public_path('storage'))) {
                try {
                    Artisan::call('storage:link');
                    $output .= "\n".trim(Artisan::output());
                } catch (Throwable $e) {
                    $output .= "\nstorage:link skipped: ".$e->getMessage();
                }
            }

            Log::info('Admin ran safe migrate', [
                'user_id' => $request->user()?->id,
                'pending_before' => $before['pending'],
            ]);

            $after = $this->payload();

            return response()->json([
                'message' => 'Pending table updates applied successfully.',
                'applied' => $before['pending'],
                'output' => $output,
                'health' => $after,
            ]);
        } catch (Throwable $e) {
            Log::error('Admin migrate failed', [
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Migration failed: '.$e->getMessage(),
                'health' => $this->payload(),
            ], 500);
        }
    }

    private function payload(): array
    {
        $dbOk = false;
        $dbError = null;

        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            $dbOk = true;
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        $migrations = $this->migrationReport();
        $key = (string) config('app.key');

        return [
            'ok' => $dbOk && $migrations['pending_count'] === 0,
            'service' => 'swachha-api',
            'app' => config('app.name'),
            'env' => config('app.env'),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'app_url' => config('app.url'),
            'app_key_ok' => $key !== '' && str_starts_with($key, 'base64:'),
            'database' => [
                'connected' => $dbOk,
                'driver' => config('database.default'),
                'error' => $dbError,
            ],
            'migrations' => [
                'ran_count' => $migrations['ran_count'],
                'pending_count' => $migrations['pending_count'],
                'pending' => $migrations['pending'],
                'needs_update' => $migrations['pending_count'] > 0,
            ],
            'storage' => [
                'link_exists' => File::exists(public_path('storage')),
                'uploads_writable' => is_writable(storage_path('app/public')),
                'installed_lock' => File::exists(storage_path('app/INSTALLED')),
            ],
            'time' => now()->toIso8601String(),
        ];
    }

    private function migrationReport(): array
    {
        $pending = [];
        $ranCount = 0;
        $connected = false;

        try {
            DB::connection()->getPdo();
            $connected = true;

            if (! Schema::hasTable('migrations')) {
                // All migration files are pending until first migrate
                $pending = $this->migrationFiles();
            } else {
                $ran = DB::table('migrations')->pluck('migration')->all();
                $ranCount = count($ran);
                $ranLookup = array_fill_keys($ran, true);

                foreach ($this->migrationFiles() as $name) {
                    if (! isset($ranLookup[$name])) {
                        $pending[] = $name;
                    }
                }
            }
        } catch (Throwable) {
            $connected = false;
        }

        return [
            'database_connected' => $connected,
            'ran_count' => $ranCount,
            'pending_count' => count($pending),
            'pending' => $pending,
        ];
    }

    /** @return list<string> */
    private function migrationFiles(): array
    {
        $dir = database_path('migrations');
        if (! is_dir($dir)) {
            return [];
        }

        $files = File::files($dir);
        $names = [];
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $names[] = $file->getFilenameWithoutExtension();
            }
        }
        sort($names);

        return $names;
    }
}
