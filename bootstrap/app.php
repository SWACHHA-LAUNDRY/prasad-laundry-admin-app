<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminOnly::class,
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/v1/payments/razorpay/webhook',
            'install', // token-gated one-time installer (Hostinger, no SSH)
        ]);

        $spa = rtrim(env('FRONTEND_URL', 'http://127.0.0.1:3000'), '/');
        $middleware->redirectGuestsTo(fn () => $spa.'/login');
        $middleware->redirectUsersTo(fn () => $spa.'/admin');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
