<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Handles order creation operations.
 */
class OrderController extends Controller
{
    /**
     * Create an order using trusted product prices.
     *
     * Products, order totals, and order items are saved
     * together so a failed operation cannot leave a partial order.
     */
    public function store(
        StoreOrderRequest $request,
        OrderCalculator $calculator
    ): JsonResponse {
        $validated = $request->validated();

        $order = DB::transaction(function () use (
            $request,
            $validated,
            $calculator
        ) {
            $productIds = array_column($validated['items'], 'product_id');

            // Lock products while reading prices to prevent concurrent updates.
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Recheck availability because a product may change after validation.
            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => 'One or more products are no longer available.',
                ]);
            }

            // An order must use one currency for all its products.
            $currencies = $products->pluck('currency')
                ->map(fn ($currency) => strtoupper($currency))
                ->unique();

            if ($currencies->count() !== 1) {
                throw ValidationException::withMessages([
                    'items' => 'All products in an order must use the same currency.',
                ]);
            }

            $calculatorItems = [];

            foreach ($validated['items'] as $item) {
                $product = $products->get($item['product_id']);

                $calculatorItems[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                ];
            }

            $totals = $calculator->calculate(
                $calculatorItems,
                (int) config('orders.tax_rate_basis_points', 0)
            );

            $order = Order::create([
                'user_id' => $request->user()->id,
                'order_number' => 'ORD-' . (string) Str::ulid(),
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $totals['subtotal'],
                'tax_amount' => $totals['tax_amount'],
                'total_amount' => $totals['total_amount'],
                'currency' => strtoupper($currencies->first()),
                'notes' => $validated['notes'] ?? null,
            ]);

            // Store product name and price snapshots for order history.
            $order->items()->createMany($totals['items']);

            return $order->load('items');
        });

        return response()->json([
            'status' => true,
            'message' => 'Order created successfully.',
            'data' => $order,
        ], 201);
    }
}
