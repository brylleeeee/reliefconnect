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
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Railway (and ngrok) sit in front of the app as a proxy; trust it so
        // Laravel sees the real https:// scheme and client IP.
        $middleware->trustProxies(at: '*');

        // Audit trail: records every successful change (see App\Http\Middleware\LogActivity)
        $middleware->appendToGroup('api', \App\Http\Middleware\LogActivity::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
