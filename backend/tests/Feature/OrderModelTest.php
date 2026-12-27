<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_have_multiple_orders(): void
    {
        $user = User::factory()->create();

        Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-001',
            'subtotal' => 20.00,
            'tax_amount' => 2.00,
            'total_amount' => 22.00,
        ]);

        Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-002',
            'subtotal' => 30.00,
            'tax_amount' => 3.00,
            'total_amount' => 33.00,
        ]);

        $this->assertCount(2, $user->orders);
    }

    public function test_order_can_have_multiple_items(): void
    {
        $user = User::factory()->create();

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-003',
            'subtotal' => 25.00,
            'tax_amount' => 2.50,
            'total_amount' => 27.50,
        ]);

        $order->items()->createMany([
            [
                'product_name' => 'Coffee',
                'quantity' => 2,
                'unit_price' => 5.00,
                'line_total' => 10.00,
            ],
            [
                'product_name' => 'Sandwich',
                'quantity' => 1,
                'unit_price' => 15.00,
                'line_total' => 15.00,
            ],
        ]);

        $this->assertCount(2, $order->items);
    }

    public function test_deleting_order_removes_its_items(): void
    {
        $user = User::factory()->create();

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-004',
            'subtotal' => 10.00,
            'tax_amount' => 1.00,
            'total_amount' => 11.00,
        ]);

        $item = $order->items()->create([
            'product_name' => 'Coffee',
            'quantity' => 2,
            'unit_price' => 5.00,
            'line_total' => 10.00,
        ]);

        $order->delete();

        $this->assertDatabaseMissing('orders', [
            'id' => $order->id,
        ]);

        $this->assertDatabaseMissing('order_items', [
            'id' => $item->id,
        ]);
    }

    public function test_order_preserves_decimal_money_values(): void
    {
        $user = User::factory()->create();

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-005',
            'subtotal' => 19.99,
            'tax_amount' => 1.50,
            'total_amount' => 21.49,
        ]);

        $order->refresh();

        $this->assertSame('19.99', $order->subtotal);
        $this->assertSame('1.50', $order->tax_amount);
        $this->assertSame('21.49', $order->total_amount);
    }
}