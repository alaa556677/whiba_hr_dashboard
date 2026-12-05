<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The envelope every API response uses:
 * {"success": bool, "message": string, "error_code": string|null, "data": mixed}.
 */
class ApiResponse
{
    public static function success(mixed $data = null, ?string $message = null, int $status = 200): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return new JsonResponse([
            'success' => true,
            'message' => $message ?? __('api.messages.ok'),
            'error_code' => null,
            'data' => $data,
        ], $status);
    }

    public static function error(string $errorCode, ?string $message = null, int $status = 422, mixed $data = null): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'message' => $message ?? __("api.errors.{$errorCode}"),
            'error_code' => $errorCode,
            'data' => $data,
        ], $status);
    }

    /**
     * A paginated list: data.items + data.meta (+ any extra keys).
     *
     * @param  class-string<JsonResource>  $resource
     * @param  array<string, mixed>  $extra
     */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, array $extra = [], ?string $message = null): JsonResponse
    {
        return self::success(array_merge([
            'items' => $resource::collection($paginator->getCollection())->resolve(request()),
            'meta' => self::meta($paginator),
        ], $extra), $message);
    }

    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
