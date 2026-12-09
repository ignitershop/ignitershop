<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Libraries;

use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Discounts\Enums\DiscountType;

/**
 * The money of a discount, in integer gross cents only.
 *
 * - percentage: the share of the eligible goods, rounded half up once on
 *   their total (value in basis points, 1000 = 10 %)
 * - fixed amount: the value, at most what the eligible goods cost
 * - free shipping: the shipping price; the goods are untouched
 *
 * The goods amount is spread over the eligible lines in proportion to
 * what is left of each (largest remainder, CartCalculator::allocate), so
 * the parts add up to the amount exactly, no line goes below zero and no
 * cent is lost.
 *
 * @internal
 */
final class DiscountMath
{
    /**
     * @param array<int, int> $eligible      cart item id => gross cents still left on the line
     * @param int             $shippingGross shipping price still left
     *
     * @return array{lines: array<int, int>, shipping: int} item id => cents off the line (only lines that get some), cents off shipping
     */
    public static function amounts(DiscountType $type, int $value, array $eligible, int $shippingGross): array
    {
        $eligible = array_filter($eligible, static fn (int $gross): bool => $gross > 0);

        if ($type === DiscountType::FreeShipping) {
            return ['lines' => [], 'shipping' => max(0, $shippingGross)];
        }

        $total  = array_sum($eligible);
        $amount = match ($type) {
            DiscountType::Percentage  => intdiv($total * max(0, min($value, 10000)) + 5000, 10000),
            DiscountType::FixedAmount => max(0, $value),
        };
        $amount = min($amount, $total);

        $lines = [];

        foreach (CartCalculator::allocate($amount, $eligible) as $itemId => $part) {
            if ($part > 0) {
                $lines[(int) $itemId] = $part;
            }
        }

        return ['lines' => $lines, 'shipping' => 0];
    }

    /**
     * "12,5" or "12.5" percent as basis points (1250); null when it is not
     * a number from 0.01 to 100 with at most two decimals.
     */
    public static function percentToBasisPoints(string $percent): ?int
    {
        if (preg_match('/\A(\d{1,3})(?:[.,](\d{1,2}))?\z/', trim($percent), $matches) !== 1) {
            return null;
        }

        $basisPoints = (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');

        return $basisPoints >= 1 && $basisPoints <= 10000 ? $basisPoints : null;
    }

    /**
     * 1250 => "12,5", 1000 => "10".
     */
    public static function basisPointsToPercent(int $basisPoints, string $decimalSeparator = ','): string
    {
        $whole    = intdiv($basisPoints, 100);
        $fraction = rtrim(sprintf('%02d', $basisPoints % 100), '0');

        return $fraction === '' ? (string) $whole : $whole . $decimalSeparator . $fraction;
    }
}
