<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'host.approved' => \App\Http\Middleware\EnsureHostApproved::class,
            'host.active' => \App\Http\Middleware\EnsureHostActive::class,
            'staff' => \App\Http\Middleware\EnsureStaff::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e): void {
            if ($e instanceof ValidationException || $e instanceof AuthenticationException) {
                return;
            }

            $request = request();
            Log::error('Unhandled application exception', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'url' => $request?->fullUrl(),
                'method' => $request?->method(),
                'ip' => $request?->ip(),
                'user_id' => $request?->user()?->id,
                'timestamp' => now()->toIso8601String(),
                'trace' => $e->getTraceAsString(),
            ]);
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return response()->json([
                    'message' => $e->getMessage() ?: 'Please check the highlighted fields and try again.',
                    'errors' => $e->errors(),
                ], 422);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json([
                    'message' => 'Unauthenticated. Please sign in to continue.',
                ], 401);
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                return response()->json([
                    'message' => 'You do not have permission to perform this action.',
                ], 403);
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return response()->json([
                    'message' => 'The requested resource was not found.',
                ], 404);
            }

            if ($e instanceof ThrottleRequestsException) {
                return response()->json([
                    'message' => 'Too many requests. Please wait a moment and try again.',
                ], 429);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                if ($status >= 500) {
                    return response()->json([
                        'message' => 'Something went wrong. Please try again later.',
                    ], $status);
                }

                $safeDefault = match ($status) {
                    400 => 'Invalid request. Please check your input and try again.',
                    401 => 'Unauthenticated. Please sign in to continue.',
                    403 => 'You do not have permission to perform this action.',
                    404 => 'The requested resource was not found.',
                    default => 'Unable to process your request. Please try again.',
                };

                return response()->json([
                    'message' => $e->getMessage() ?: $safeDefault,
                ], $status);
            }

            $payload = [
                'message' => 'Something went wrong. Please try again later.',
            ];

            if (app()->environment('local') && config('app.debug')) {
                $payload['debug_detail'] = $e->getMessage();
            }

            return response()->json($payload, 500);
        });
    })->create();
