<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use App\Exceptions\IdempotencyServerError;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ], 401);
        }

        $key = $request->header('Idempotency-Key');

        if (!$key || strlen($key) > 100) {
            return response()->json([
                'status' => false,
                'message' => 'A valid Idempotency-Key header is required.',
                'data' => null,
            ], 400);
        }

        $requestData = [
            'method' => $request->method(),
            'path' => $request->path(),
            'input' => $request->all(),
        ];

        $requestHash = hash(
            'sha256',
            json_encode($requestData, JSON_THROW_ON_ERROR)
        );

        try {
            return DB::transaction(function () use (
                $user,
                $key,
                $requestHash,
                $request,
                $next
            ) {
                try {
                    $record = IdempotencyKey::create([
                        'user_id' => $user->id,
                        'key' => $key,
                        'request_hash' => $requestHash,
                    ]);
                } catch (QueryException $exception) {
                    // Only handle a failure from the idempotency insert.
                    // Other database errors must not be treated as duplicates.
                    $existing = IdempotencyKey::where('user_id', $user->id)
                        ->where('key', $key)
                        ->first();

                    if (!$existing) {
                        throw $exception;
                    }

                    if (!hash_equals($existing->request_hash, $requestHash)) {
                        return response()->json([
                            'status' => false,
                            'message' => 'This Idempotency-Key was already used with different request data.',
                            'data' => null,
                        ], 409);
                    }

                    if ($existing->response_status === null) {
                        return response()->json([
                            'status' => false,
                            'message' => 'This request is already being processed. Please retry shortly.',
                            'data' => null,
                        ], 409)->header('Retry-After', '2');
                    }

                    return response()->json(
                        $existing->response_body,
                        $existing->response_status
                    );
                }

                $response = $next($request);

                if ($response->isServerError()) {
                    throw new IdempotencyServerError($response);
                }

                $content = $response->getContent();

                $responseBody = $content !== false && $content !== ''
                    ? json_decode($content, true)
                    : null;

                if (json_last_error() !== JSON_ERROR_NONE) {
                    $responseBody = [
                        'raw_response' => $content,
                    ];
                }

                $record->update([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $responseBody,
                ]);
                    return $response;
                });
            } catch (IdempotencyServerError $exception) {
                return $exception->response;
            }
    }
}
