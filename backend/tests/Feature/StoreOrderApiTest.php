<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOrderApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_create_order(): void
    {
        $response = $this->postJson('/api/orders', [
            'items' => [],
        ]);

        $response->assertUnauthorized();
    }

    public function test_idempotency_key_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/orders', [
            'items' => [
                [
                    'product_id' => 1,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertBadRequest();
    }

    public function test_valid_order_request_creates_an_order(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'price' => 25.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'order-test-001')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 2,
                    ],
                ],
                'notes' => 'Test order',
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.subtotal', '50.00')
            ->assertJsonPath('data.tax_amount', '0.00')
            ->assertJsonPath('data.total_amount', '50.00')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.product_name', 'Test Product')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', '25.00')
            ->assertJsonPath('data.items.0.line_total', '50.00');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'subtotal' => '50.00',
            'tax_amount' => '0.00',
            'total_amount' => '50.00',
            'currency' => 'USD',
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('data.id'),
            'product_id' => $product->id,
            'product_name' => 'Test Product',
            'quantity' => 2,
            'unit_price' => '25.00',
            'line_total' => '50.00',
        ]);
    }

    public function test_inactive_product_is_rejected(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Inactive Product',
            'sku' => 'TEST-002',
            'price' => 10.00,
            'currency' => 'USD',
            'is_active' => false,
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'order-test-002')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_id');
    }

    public function test_nonexistent_product_is_rejected(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'order-test-003')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => 999999,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_id');
    }

    public function test_duplicate_product_ids_are_rejected(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Duplicate Test Product',
            'sku' => 'TEST-003',
            'price' => 15.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'order-test-004')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 1,
                    ],
                    [
                        'product_id' => $product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('items.1.product_id');
    }

    public function test_client_cannot_supply_product_price(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Price Protection Product',
            'sku' => 'TEST-004',
            'price' => 20.00,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'order-test-005')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 1,
                        'price' => 0.01,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('items.0');
    }

    public function test_duplicate_order_request_does_not_create_another_order(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Idempotency Product',
            'sku' => 'IDEM-001',
            'price' => '30.00',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $payload = [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ];

        $firstResponse = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'duplicate-order-001')
            ->postJson('/api/orders', $payload);

        $secondResponse = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'duplicate-order-001')
            ->postJson('/api/orders', $payload);

        $firstResponse->assertCreated();
        $secondResponse->assertCreated();

        $this->assertSame(
            $firstResponse->json('data.id'),
            $secondResponse->json('data.id')
        );

        $this->assertSame(
            $firstResponse->json('data.order_number'),
            $secondResponse->json('data.order_number')
        );

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_same_idempotency_key_with_different_order_data_returns_conflict(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Conflict Test Product',
            'sku' => 'CONFLICT-001',
            'price' => '20.00',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $firstResponse = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'conflict-order-001')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $firstResponse->assertCreated();

        $secondResponse = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'conflict-order-001')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $product->id,
                        'quantity' => 5,
                    ],
                ],
            ]);

        $secondResponse->assertConflict();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_order_rejects_products_with_different_currencies(): void
    {
        $user = User::factory()->create();

        $usdProduct = Product::create([
            'name' => 'USD Product',
            'sku' => 'USD-001',
            'price' => '20.00',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $eurProduct = Product::create([
            'name' => 'EUR Product',
            'sku' => 'EUR-001',
            'price' => '15.00',
            'currency' => 'EUR',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'mixed-currency-001')
            ->postJson('/api/orders', [
                'items' => [
                    [
                        'product_id' => $usdProduct->id,
                        'quantity' => 1,
                    ],
                    [
                        'product_id' => $eurProduct->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }
}