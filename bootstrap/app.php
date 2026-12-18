<?php

use App\Http\Middleware\ApiAuthMiddleware;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'));
        $middleware->throttleApi('api');
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
        $middleware->prependToPriorityList(ThrottleRequests::class, ApiAuthMiddleware::class);

        $middleware->web(append: [
            \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $headers = $exception->getHeaders();
            $retryAfter = (int) ($headers['Retry-After'] ?? 60);

            return response()->json([
                'message' => "Terlalu banyak permintaan. Silakan tunggu {$retryAfter} detik sebelum mencoba lagi.",
                'retry_after' => $retryAfter,
            ], 429, $headers);
        });
    })->create();
