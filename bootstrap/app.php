<?php

use App\Http\Middleware\EnsureParentOwnsStudent;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(base_path('routes/api_v1.php'));

            Route::middleware(['api', 'auth:sanctum', 'abilities:staff', 'throttle:api-v1-write'])
                ->prefix('api/v1/staff')
                ->name('api.v1.staff.')
                ->group(base_path('routes/api_v1_staff.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'parent.student' => EnsureParentOwnsStudent::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'logout',
            'student/logout',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::fail(
                    'VALIDATION_FAILED',
                    $e->getMessage() ?: 'The given data was invalid.',
                    422,
                    $e->errors(),
                );
            }

            if ($e instanceof AuthenticationException) {
                return ApiResponse::fail('UNAUTHENTICATED', $e->getMessage() ?: 'Unauthenticated.', 401);
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                return ApiResponse::fail('FORBIDDEN', $e->getMessage() ?: 'Forbidden.', 403);
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return ApiResponse::fail('NOT_FOUND', 'Resource not found.', 404);
            }

            if ($e instanceof ThrottleRequestsException) {
                return ApiResponse::fail('RATE_LIMITED', 'Too many requests.', 429);
            }

            if ($e instanceof HttpExceptionInterface) {
                return ApiResponse::fail(
                    'HTTP_ERROR',
                    $e->getMessage() ?: 'Request failed.',
                    $e->getStatusCode(),
                );
            }

            return ApiResponse::fail(
                'SERVER_ERROR',
                config('app.debug') ? $e->getMessage() : 'Internal server error.',
                500,
            );
        });
    })->create();
