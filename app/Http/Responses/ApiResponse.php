<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Builds the envelopes every API v1 endpoint returns.
 *
 * Success: { "data": ..., "meta": { ... } }   (meta only when present)
 * Error:   { "error": { "code", "message", "details", "request_id" } }
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function success(mixed $data, array $meta = [], int $status = 200, array $headers = []): JsonResponse
    {
        $body = ['data' => $data];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        return new JsonResponse($body, $status, $headers);
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    public static function created(mixed $data, array $headers = []): JsonResponse
    {
        return self::success($data, status: 201, headers: $headers);
    }

    public static function noContent(): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $headers
     */
    public static function error(
        string $code,
        string $message,
        int $status,
        array $details = [],
        ?string $requestId = null,
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
                'request_id' => $requestId,
            ],
        ], $status, $headers);
    }
}
