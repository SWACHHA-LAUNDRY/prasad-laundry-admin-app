<?php

use App\Http\Controllers\InstallController;
use Illuminate\Support\Facades\Route;

$spa = rtrim(env('FRONTEND_URL', 'http://127.0.0.1:5173'), '/');

Route::get('/', function () use ($spa) {
    return redirect()->away($spa.'/login');
});

/** One-time Hostinger installer (no SSH): create tables + seed */
Route::get('/install', [InstallController::class, 'show']);
Route::post('/install', [InstallController::class, 'run']);

Route::any('/admin/{path?}', function () use ($spa) {
    return redirect()->away($spa.'/admin');
})->where('path', '.*');
