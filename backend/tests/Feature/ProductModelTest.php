<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_item_can_be_associated_with_product(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Coffee',
            'sku' => 'COF-001',
            'price' => 5.00,
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-101',
            'subtotal' => 10.00,
            'tax_amount' => 1.00,
            'total_amount' => 11.00,
        ]);

        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => $product->price,
            'line_total' => 10.00,
        ]);

        $this->assertSame($product->id, $item->product->id);
    }

    public function test_product_price_preserves_decimal_values(): void
    {
        $product = Product::create([
            'name' => 'Sandwich',
            'sku' => 'SAN-001',
            'price' => 19.99,
        ]);

        $product->refresh();

        $this->assertSame('19.99', $product->price);
    }

    public function test_deleting_product_preserves_order_item(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Coffee',
            'sku' => 'COF-002',
            'price' => 5.00,
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-102',
            'subtotal' => 10.00,
            'tax_amount' => 1.00,
            'total_amount' => 11.00,
        ]);

        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => $product->price,
            'line_total' => 10.00,
        ]);

        $product->delete();

        $item->refresh();

        $this->assertNull($item->product_id);
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'product_name' => 'Coffee',
            'unit_price' => '5.00',
        ]);
    }

    public function test_order_item_keeps_historical_product_snapshot(): void
    {
        $user = User::factory()->create();

        $product = Product::create([
            'name' => 'Coffee',
            'sku' => 'COF-003',
            'price' => 5.00,
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-103',
            'subtotal' => 10.00,
            'tax_amount' => 1.00,
            'total_amount' => 11.00,
        ]);

        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => $product->price,
            'line_total' => 10.00,
        ]);

        $product->update([
            'name' => 'Premium Coffee',
            'price' => 8.00,
        ]);

        $item->refresh();

        $this->assertSame('Coffee', $item->product_name);
        $this->assertSame('5.00', $item->unit_price);
        $this->assertSame('Premium Coffee', $item->product->name);
    }
}