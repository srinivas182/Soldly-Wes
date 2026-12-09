<?php

namespace App\Domain\Api\V2;

use Illuminate\Http\JsonResponse;

/**
 * Errors in API v2 are RFC 9457 problem details, in plain English, with a stable `code`.
 */
final class Problem
{
    public const TITLES = [
        400 => 'Bad request', 401 => 'Not signed in', 403 => 'Not allowed', 404 => 'Not found', 409 => 'Conflict',
        410 => 'Gone', 422 => 'Check the details', 429 => 'Too many requests', 500 => 'Something went wrong',
    ];

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    public static function response(int $status, string $code, string $detail, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json([
            'type' => 'https://'.config('soldly.domains.developers').'/docs/errors#'.$code,
            'title' => self::TITLES[$status] ?? 'Error',
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
            ...$extra,
        ], $status, ['Content-Type' => 'application/problem+json', ...$headers]);
    }
}
