<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\OrderCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class OrderCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_subtotal_for_multiple_products(): void
    {
        $productOne = $this->createProduct('Product One', 'CALC-001', '25.00');
        $productTwo = $this->createProduct('Product Two', 'CALC-002', '10.50');

        $result = app(OrderCalculator::class)->calculate([
            ['product' => $productOne, 'quantity' => 2],
            ['product' => $productTwo, 'quantity' => 3],
        ], 0);

        $this->assertSame('81.50', $result['subtotal']);
        $this->assertSame('0.00', $result['tax_amount']);
        $this->assertSame('81.50', $result['total_amount']);
    }

    public function test_it_calculates_zero_percent_tax(): void
    {
        $product = $this->createProduct('Tax Free Product', 'CALC-003', '50.00');

        $result = app(OrderCalculator::class)->calculate([
            ['product' => $product, 'quantity' => 2],
        ], 0);

        $this->assertSame('100.00', $result['subtotal']);
        $this->assertSame('0.00', $result['tax_amount']);
        $this->assertSame('100.00', $result['total_amount']);
    }

    public function test_it_calculates_ten_percent_tax(): void
    {
        $product = $this->createProduct('Taxed Product', 'CALC-004', '50.00');

        $result = app(OrderCalculator::class)->calculate([
            ['product' => $product, 'quantity' => 2],
        ], 1000);

        $this->assertSame('100.00', $result['subtotal']);
        $this->assertSame('10.00', $result['tax_amount']);
        $this->assertSame('110.00', $result['total_amount']);
    }

    public function test_it_rounds_tax_to_nearest_cent(): void
    {
        $product = $this->createProduct('Rounding Product', 'CALC-005', '0.05');

        $result = app(OrderCalculator::class)->calculate([
            ['product' => $product, 'quantity' => 1],
        ], 1000);

        $this->assertSame('0.01', $result['tax_amount']);
        $this->assertSame('0.06', $result['total_amount']);
    }

    public function test_it_rejects_invalid_tax_rate(): void
    {
        $product = $this->createProduct('Invalid Tax Product', 'CALC-006', '10.00');

        $this->expectException(InvalidArgumentException::class);

        app(OrderCalculator::class)->calculate([
            ['product' => $product, 'quantity' => 1],
        ], 10001);
    }

    private function createProduct(string $name, string $sku, string $price): Product
    {
        return Product::create([
            'name' => $name,
            'sku' => $sku,
            'price' => $price,
            'currency' => 'USD',
            'is_active' => true,
        ]);
    }
}