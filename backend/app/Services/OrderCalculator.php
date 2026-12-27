<?php

namespace App\Services;

use App\Models\Product;
use InvalidArgumentException;

/**
 * Calculates order item totals, subtotal, tax, and final amount.
 *
 * Uses integer cents for monetary calculations to avoid
 * floating-point precision errors.
 */
class OrderCalculator
{
    /**
     * Calculate order totals using trusted product prices.
     *
     * @param array $items Products and their requested quantities.
     * @param int $taxRateBasisPoints Tax rate (1000 = 10%).
     * @return array Calculated items, subtotal, tax, and total.
     */
    public function calculate(array $items, int $taxRateBasisPoints): array
    {
        if ($taxRateBasisPoints < 0 || $taxRateBasisPoints > 10000) {
            throw new InvalidArgumentException('Invalid tax rate.');
        }

        $subtotalCents = 0;
        $calculatedItems = [];

        foreach ($items as $item) {
            /** @var Product $product */
            $product = $item['product'];

            $quantity = (int) $item['quantity'];

            $unitPriceCents = $this->toCents($product->price);
            $lineTotalCents = $unitPriceCents * $quantity;

            $subtotalCents += $lineTotalCents;

            $calculatedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $this->formatMoney($unitPriceCents),
                'line_total' => $this->formatMoney($lineTotalCents),
            ];
        }

        // Basis points use 10,000 as the denominator.
        // Split the calculation to reduce the risk of integer overflow.
        $taxWhole = intdiv($subtotalCents, 10000);
        $taxRemainder = $subtotalCents % 10000;

        $taxCents = ($taxWhole * $taxRateBasisPoints)
            + intdiv(
                ($taxRemainder * $taxRateBasisPoints) + 5000,
                10000
            );

        $totalCents = $subtotalCents + $taxCents;

        return [
            'items' => $calculatedItems,
            'subtotal' => $this->formatMoney($subtotalCents),
            'tax_amount' => $this->formatMoney($taxCents),
            'total_amount' => $this->formatMoney($totalCents),
        ];
    }

    /**
     * Convert a decimal monetary amount into integer cents.
     */
    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            '00'
        );

        return ((int) $whole * 100) + (int) str_pad(
            substr($fraction, 0, 2),
            2,
            '0'
        );
    }

    /**
     * Convert integer cents into a two-decimal monetary string.
     */
    private function formatMoney(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}