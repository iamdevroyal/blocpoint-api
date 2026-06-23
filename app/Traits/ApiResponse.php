<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Provides standardized JSON API response methods.
 *
 * All responses follow the format: { "data": {...} } for success
 * and { "error": "...", "details": {...} } for errors.
 */
trait ApiResponse
{
    /**
     * Return a successful JSON response with data.
     *
     * @param  mixed  $data     The response payload
     * @param  int    $status   HTTP status code (default: 200)
     * @param  string|null $message Optional success message
     * @return \Illuminate\Http\JsonResponse
     */
    protected function success(mixed $data = null, int $status = 200, ?string $message = null): JsonResponse
    {
        $response = ['data' => $data];

        if ($message) {
            $response['message'] = $message;
        }

        return response()->json($response, $status);
    }

    /**
     * Return a created (201) JSON response.
     *
     * @param  mixed  $data  The created resource
     * @return \Illuminate\Http\JsonResponse
     */
    protected function created(mixed $data = null): JsonResponse
    {
        return $this->success($data, 201);
    }

    /**
     * Return a no-content (204) response.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function noContent(): JsonResponse
    {
        return response()->json(null, 204);
    }

    /**
     * Return an error JSON response.
     *
     * @param  string  $message  Error message
     * @param  int     $status   HTTP status code (default: 400)
     * @param  array   $details  Additional error details
     * @return \Illuminate\Http\JsonResponse
     */
    protected function error(string $message, int $status = 400, array $details = []): JsonResponse
    {
        $response = [
            'error'   => $message,
            'message' => $message, // Added for frontend compatibility
        ];

        if (! empty($details)) {
            $response['details'] = $details;
        }

        return response()->json($response, $status);
    }

    /**
     * Return a paginated JSON response.
     *
     * @param  \Illuminate\Http\Resources\Json\ResourceCollection  $collection
     * @return \Illuminate\Http\JsonResponse
     */
    protected function paginated(ResourceCollection $collection): JsonResponse
    {
        return $collection->response();
    }
}
