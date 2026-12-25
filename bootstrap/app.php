<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (QueryException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $errorInfo = $exception->errorInfo;
            $sqlState = is_array($errorInfo) ? (string) ($errorInfo[0] ?? '') : '';
            $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;

            if ($sqlState === '45000') {
                return response()->json([
                    'message' => 'Operasi ditolak oleh aturan integritas data.',
                ], 422);
            }

            if ($sqlState === '40001' && $driverCode === 1213) {
                return response()->json([
                    'message' => 'Permintaan tidak dapat diproses karena konflik atau waktu tunggu database. Silakan coba lagi.',
                ], 409);
            }

            if ($sqlState === 'HY000' && $driverCode === 1205) {
                return response()->json([
                    'message' => 'Permintaan tidak dapat diproses karena konflik atau waktu tunggu database. Silakan coba lagi.',
                ], 409);
            }

            return null;
        });
    })->create();
