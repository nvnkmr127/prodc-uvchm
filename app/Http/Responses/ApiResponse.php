<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use stdClass;

class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function ok(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'error' => null,
            'meta' => $meta === [] ? new stdClass : $meta,
        ], $status);
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     */
    public static function fail(string $code, string $message, int $status = 400, ?array $errors = null): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($errors !== null) {
            $error['errors'] = $errors;
        }

        return response()->json([
            'success' => false,
            'data' => null,
            'error' => $error,
            'meta' => null,
        ], $status);
    }
}
