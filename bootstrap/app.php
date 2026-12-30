<?php

use App\Domain\Shared\Enums\ErrorCode;
use App\Domain\Shared\Exceptions\DomainException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAdminActive;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\ForceJson;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\SecurityHeaders;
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
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ForceJson::class);
        $middleware->append(RequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));

        $middleware->alias([
            'active.user' => EnsureActiveUser::class,
            'admin.active' => EnsureAdminActive::class,
            'admin.role' => EnsureAdminRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApiRequest = static fn (Request $request): bool => $request->is('api/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $isApiRequest($request) || $request->expectsJson(),
        );

        $exceptions->render(function (DomainException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                $e->errorCode,
                $e->getMessage(),
                $e->fields,
                $e->headers,
                $e->retryAfter,
            );
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ErrorCode::VALIDATION_FAILED,
                fields: $e->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(ErrorCode::AUTH_REQUIRED);
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(ErrorCode::FORBIDDEN);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            $headers = $e->getHeaders();
            $retryAfter = isset($headers['Retry-After']) ? (int) $headers['Retry-After'] : null;

            return ApiResponse::error(
                ErrorCode::RATE_LIMITED,
                headers: $headers,
                retryAfter: $retryAfter,
            );
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(ErrorCode::METHOD_NOT_ALLOWED);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(ErrorCode::NOT_FOUND);
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            $requestId = $request->attributes->get('request_id', 'unknown');

            try {
                Log::error('Unhandled API exception', [
                    'exception' => $e::class,
                    'request_id' => $requestId,
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            } catch (Throwable $loggingError) {
                error_log(sprintf(
                    'API exception logging failed: request_id=%s exception=%s logger_exception=%s',
                    $requestId,
                    $e::class,
                    $loggingError::class,
                ));
            }

            return ApiResponse::error(ErrorCode::SERVER_ERROR);
        });
    })->create();
