<?php

namespace Tests\Feature;

use App\Http\Middleware\IdempotencyMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private static int $handlerCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        self::$handlerCalls = 0;

        Route::post('/_test/idempotency', function () {
            self::$handlerCalls++;

            return response()->json([
                'status' => true,
                'message' => 'Request processed.',
                'data' => [
                    'call' => self::$handlerCalls,
                ],
            ]);
        })->middleware(IdempotencyMiddleware::class);

        Route::post('/_test/idempotency-failure', function () {
            throw new \RuntimeException('Simulated request failure.');
        })->middleware(IdempotencyMiddleware::class);

        Route::post('/_test/idempotency-server-error', function () {
            User::factory()->create();

            return response()->json([
                'message' => 'Simulated server error.',
            ], 500);
        })->middleware(IdempotencyMiddleware::class);
    }

    public function test_duplicate_request_returns_original_response(): void
    {
        $user = User::factory()->create();

        $headers = [
            'Idempotency-Key' => 'test-order-001',
        ];

        $firstResponse = $this->actingAs($user)
            ->postJson('/_test/idempotency', [
                'customer' => 'John',
                'amount' => 1000,
            ], $headers);

        $secondResponse = $this->actingAs($user)
            ->postJson('/_test/idempotency', [
                'customer' => 'John',
                'amount' => 1000,
            ], $headers);

        $firstResponse->assertOk();
        $secondResponse->assertOk();

        $secondResponse->assertExactJson($firstResponse->json());

        $this->assertSame(1, self::$handlerCalls);
    }

    public function test_same_key_with_different_request_data_returns_conflict(): void
    {
        $user = User::factory()->create();

        $headers = [
            'Idempotency-Key' => 'test-order-002',
        ];

        $this->actingAs($user)
            ->postJson('/_test/idempotency', [
                'customer' => 'John',
                'amount' => 1000,
            ], $headers)
            ->assertOk();

        $this->actingAs($user)
            ->postJson('/_test/idempotency', [
                'customer' => 'Sarah',
                'amount' => 2000,
            ], $headers)
            ->assertStatus(409);

        $this->assertSame(1, self::$handlerCalls);
    }

    public function test_different_users_can_use_the_same_key(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $headers = [
            'Idempotency-Key' => 'shared-test-key',
        ];

        $this->actingAs($firstUser)
            ->postJson('/_test/idempotency', [
                'amount' => 1000,
            ], $headers)
            ->assertOk();

        $this->actingAs($secondUser)
            ->postJson('/_test/idempotency', [
                'amount' => 1000,
            ], $headers)
            ->assertOk();

        $this->assertSame(2, self::$handlerCalls);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->postJson('/_test/idempotency', [
            'amount' => 1000,
        ], [
            'Idempotency-Key' => 'unauthenticated-test',
        ])->assertUnauthorized();

        $this->assertSame(0, self::$handlerCalls);
    }

    public function test_missing_idempotency_key_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/_test/idempotency', [
                'amount' => 1000,
            ])
            ->assertStatus(400);

        $this->assertSame(0, self::$handlerCalls);
    }

    public function test_failed_request_rolls_back_idempotency_record(): void
    {
        $user = User::factory()->create();

        $key = 'test-failed-request';

        $this->actingAs($user)
            ->postJson('/_test/idempotency-failure', [
                'amount' => 1000,
            ], [
                'Idempotency-Key' => $key,
            ])
            ->assertServerError();

        $this->assertDatabaseMissing('idempotency_keys', [
            'user_id' => $user->id,
            'key' => $key,
        ]);
    }

    public function test_server_error_rolls_back_endpoint_database_changes(): void
    {
        $user = User::factory()->create();

        $initialUserCount = User::count();

        $key = 'test-server-error';

        $this->actingAs($user)
            ->postJson('/_test/idempotency-server-error', [], [
                'Idempotency-Key' => $key,
            ])
            ->assertServerError();

        $this->assertSame($initialUserCount, User::count());

        $this->assertDatabaseMissing('idempotency_keys', [
            'user_id' => $user->id,
            'key' => $key,
        ]);
    }
}
