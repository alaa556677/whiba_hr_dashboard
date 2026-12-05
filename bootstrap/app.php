<?php

use App\Http\Middleware\EnsureEmployeeIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\SetApiLocale;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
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
        $middleware->api(prepend: [SetApiLocale::class]);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('filament.admin.auth.login'));

        $middleware->alias([
            'employee.active' => EnsureEmployeeIsActive::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request): bool => $request->is('api/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $isApi($request) || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('validation_error', $exception->validator->errors()->first() ?: __('api.errors.validation_error'), 422, [
                    'errors' => $exception->errors(),
                ]);
            }
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('unauthenticated', null, 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('forbidden', null, 403);
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('not_found', null, 404);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('too_many_requests', null, 429)->withHeaders($exception->getHeaders());
            }
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('http_error', $exception->getMessage() ?: null, $exception->getStatusCode());
            }
        });

        $exceptions->render(function (Throwable $exception, Request $request) use ($isApi) {
            if ($isApi($request) && ! config('app.debug') && ! $exception instanceof HttpResponseException) {
                report($exception);

                return ApiResponse::error('server_error', null, 500);
            }
        });
    })->create();
