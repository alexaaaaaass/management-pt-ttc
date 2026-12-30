<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait HasApiResponses
{
    /**
     * Clamp pagination size between 1 and $max (default 100) to prevent unbounded queries.
     */
    protected function perPage(Request $request, int $default = 15, int $max = 100): int
    {
        return min($max, max(1, (int) $request->input('per_page', $default)));
    }

    /**
     * Standard paginated JSON envelope: { data: [...], meta: { current_page, last_page, per_page, total } }.
     */
    protected function paginated(LengthAwarePaginator $paginator, ?iterable $items = null): JsonResponse
    {
        return response()->json([
            'data' => $items !== null ? array_values(is_array($items) ? $items : iterator_to_array($items)) : $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * Standard single resource/object JSON envelope: { data: ... }.
     */
    protected function ok(mixed $data, ?string $message = null, int $status = 200): JsonResponse
    {
        $payload = ['data' => $data];

        if ($message !== null) {
            $payload = ['message' => $message] + $payload;
        }

        return response()->json($payload, $status);
    }

    /**
     * Standard created JSON envelope: { message: ..., data: ... } with HTTP 201.
     */
    protected function created(mixed $data, string $message): JsonResponse
    {
        return $this->ok($data, $message, 201);
    }
}
