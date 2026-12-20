<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One-time web installer for Hostinger (no SSH required).
 * Locked after success; requires INSTALL_TOKEN from .env.
 */
class InstallController extends Controller
{
    private function lockPath(): string
    {
        return storage_path('app/INSTALLED');
    }

    private function isLocked(): bool
    {
        return File::exists($this->lockPath());
    }

    private function tablesReady(): bool
    {
        try {
            return Schema::hasTable('users') && Schema::hasTable('migrations');
        } catch (Throwable) {
            return false;
        }
    }

    private function tokenOk(?string $token): bool
    {
        $expected = (string) env('INSTALL_TOKEN', '');

        return $expected !== '' && hash_equals($expected, (string) $token);
    }

    private function status(): array
    {
        $dbOk = false;
        $dbError = null;
        $driver = config('database.default');

        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        $key = (string) config('app.key');
        $keyOk = $key !== '' && str_starts_with($key, 'base64:');

        return [
            'locked' => $this->isLocked(),
            'tables_ready' => $this->tablesReady(),
            'database' => [
                'connected' => $dbOk,
                'driver' => $driver,
                'error' => $dbError,
            ],
            'app_key_ok' => $keyOk,
            'install_token_set' => (string) env('INSTALL_TOKEN', '') !== '',
            'can_install' => $dbOk && $keyOk && ! $this->isLocked() && ! $this->tablesReady(),
        ];
    }

    public function show(Request $request)
    {
        $status = $this->status();

        return response()->view('install', [
            'status' => $status,
            'message' => null,
            'error' => null,
            'token' => (string) $request->query('token', ''),
        ]);
    }

    public function run(Request $request)
    {
        $status = $this->status();
        $token = (string) $request->input('token', '');

        if ($this->isLocked() || $this->tablesReady()) {
            return response()->view('install', [
                'status' => $status,
                'message' => 'Already installed. For later schema updates use Admin → Server health (safe migrate). Do not delete INSTALLED unless you know what you are doing.',
                'error' => null,
                'token' => '',
            ], 409);
        }

        if (! $this->tokenOk($token)) {
            return response()->view('install', [
                'status' => $status,
                'message' => null,
                'error' => 'Invalid or missing INSTALL_TOKEN. Set it in .env, then paste the same value here.',
                'token' => '',
            ], 403);
        }

        if (! $status['database']['connected']) {
            return response()->view('install', [
                'status' => $status,
                'message' => null,
                'error' => 'Database not connected. Fix DB_* in .env first.',
                'token' => $token,
            ], 500);
        }

        if (! $status['app_key_ok']) {
            return response()->view('install', [
                'status' => $status,
                'message' => null,
                'error' => 'APP_KEY missing/invalid. Set a base64:… key in .env first.',
                'token' => $token,
            ], 500);
        }

        try {
            Artisan::call('migrate', ['--force' => true]);
            $migrateOut = Artisan::output();

            Artisan::call('db:seed', ['--force' => true]);
            $seedOut = Artisan::output();

            Artisan::call('storage:link');
            $linkOut = Artisan::output();

            File::put($this->lockPath(), now()->toIso8601String()."\n");

            return response()->view('install', [
                'status' => $this->status(),
                'message' => "Install complete.\n\n{$migrateOut}\n{$seedOut}\n{$linkOut}\nDefault admin: admin@swachhalaundry.com / password",
                'error' => null,
                'token' => '',
            ]);
        } catch (Throwable $e) {
            return response()->view('install', [
                'status' => $this->status(),
                'message' => null,
                'error' => 'Install failed: '.$e->getMessage(),
                'token' => $token,
            ], 500);
        }
    }
}
