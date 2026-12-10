<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    /**
     * @param  mixed  $data
     */
    public static function success($data = null, string $message = 'ok', int $status = 200): JsonResponse
    {
        return response()->json([
            'code' => 0,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * @param  mixed  $data
     */
    public static function error(int $code, string $message, $data = null, ?int $status = null): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $status ?? $code);
    }
}
