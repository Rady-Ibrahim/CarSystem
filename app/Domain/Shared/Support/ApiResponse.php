<?php

namespace App\Domain\Shared\Support;

use App\Domain\Shared\Enums\ErrorCode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ApiResponse
{
    public static function success(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status, $headers);
    }

    public static function message(mixed $data, string $message, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(['data' => $data, 'message' => $message], $status, $headers);
    }

    /**
     * @param  array<string, array<int, string>>  $fields
     * @param  array<string, string>  $headers
     */
    public static function error(
        ErrorCode $code,
        ?string $message = null,
        array $fields = [],
        array $headers = [],
        ?int $retryAfter = null,
        ?int $status = null,
    ): JsonResponse {
        $requestId = self::requestId();

        $payload = [
            'code' => $code->value,
            'message' => $message ?? $code->message(),
            'internal_code' => $code->internalCode(),
            'request_id' => $requestId,
        ];

        if ($fields !== []) {
            $payload['fields'] = $fields;
        }

        if ($retryAfter !== null) {
            $payload['retry_after_seconds'] = $retryAfter;
            $headers['Retry-After'] = (string) $retryAfter;
        }

        if ($requestId !== '') {
            $headers['X-Request-Id'] = $requestId;
        }

        return new JsonResponse(['error' => $payload], $status ?? $code->httpStatus(), $headers);
    }

    public static function paginated(Paginator $paginator, string $resourceClass, array $additional = []): JsonResponse
    {
        $data = $resourceClass::collection($paginator->items())->resolve();

        $meta = [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ];

        if ($paginator instanceof LengthAwarePaginator) {
            $meta['total'] = $paginator->total();
            $meta['last_page'] = $paginator->lastPage();
            $meta['has_more'] = $paginator->hasMorePages();

            $links = [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];
        } else {
            $meta['has_more'] = $paginator->hasMorePages();

            $links = [
                'first' => $paginator->url(1),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];
        }

        return new JsonResponse([
            'data' => $data,
            'meta' => $meta + $additional,
            'links' => $links,
        ]);
    }

    public static function requestId(): string
    {
        $request = request();

        if ($request instanceof Request) {
            $id = $request->attributes->get('request_id');

            if (is_string($id) && $id !== '') {
                return $id;
            }

            $header = $request->header('X-Request-Id');

            if (is_string($header) && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $header)) {
                return $header;
            }
        }

        return (string) Str::ulid();
    }

    public static function isoDate(mixed $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return CarbonImmutable::parse($date)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
