<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Libraries;

use InvalidArgumentException;
use OverflowException;

/**
 * VAT math on gross euro cents, in integers only.
 *
 * A rate is DECIMAL(5,2) ("23.00"), so it is turned into hundredths of a
 * percent (2300) and never into a float. VAT contained in a gross amount is
 *
 *     vat = round(gross * rate / (100 + rate))
 *         = round(gross * bp / (10000 + bp))       with bp = rate * 100
 *
 * rounded half away from zero, like PHP's round(). Rounding is per line,
 * so callers pass the line total, never the order total.
 *
 * @internal
 */
final class VatCalculator
{
    /**
     * VAT contained in a gross amount, in cents.
     */
    public static function vatFromGross(int $grossCents, int|string $rate): int
    {
        $basisPoints = self::toBasisPoints($rate);

        if ($basisPoints === 0 || $grossCents === 0) {
            return 0;
        }

        if ($grossCents < 0) {
            return -self::vatFromGross(-$grossCents, $rate);
        }

        $denominator = 10000 + $basisPoints;

        if ($grossCents > intdiv(PHP_INT_MAX - $denominator, 2 * $basisPoints)) {
            throw new OverflowException('Gross amount is too large for VAT calculation.');
        }

        // round(a / b) half up for a, b > 0 is floor((2a + b) / 2b).
        return intdiv(2 * $grossCents * $basisPoints + $denominator, 2 * $denominator);
    }

    /**
     * Net amount (without VAT) of a gross amount, in cents.
     */
    public static function netFromGross(int $grossCents, int|string $rate): int
    {
        return $grossCents - self::vatFromGross($grossCents, $rate);
    }

    /**
     * Gross amount (with VAT) of a net amount, in cents, rounded half up:
     * 78 at 23 % => 96.
     */
    public static function grossFromNet(int $netCents, int|string $rate): int
    {
        if ($netCents < 0) {
            throw new InvalidArgumentException('Net amount must not be negative.');
        }

        $basisPoints = self::toBasisPoints($rate);

        if ($netCents > intdiv(PHP_INT_MAX - 10000, 2 * (10000 + $basisPoints))) {
            throw new OverflowException('Net amount is too large for VAT calculation.');
        }

        // round(net × (1 + rate)) half up, in integers
        return intdiv(2 * $netCents * (10000 + $basisPoints) + 10000, 20000);
    }

    /**
     * A rate as typed ("20", "5,5", " 23.00 ") in the form it is stored
     * in: "20.00", "5.50", "23.00". Built from the digits, never a float.
     *
     * @throws InvalidArgumentException when it is not 0-100 with at most two decimals
     */
    public static function normaliseRate(string $rate): string
    {
        $basisPoints = self::toBasisPoints(str_replace(',', '.', trim($rate)));

        return sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
    }

    /**
     * "23.00" => 2300, "5.5" => 550, 19 => 1900.
     *
     * @throws InvalidArgumentException when the rate is not 0-100 with at most two decimals
     */
    public static function toBasisPoints(int|string $rate): int
    {
        $rate = (string) $rate;

        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $rate, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid VAT rate "%s".', $rate));
        }

        $basisPoints = (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');

        if ($basisPoints > 10000) {
            throw new InvalidArgumentException(sprintf('VAT rate "%s" is above 100 %%.', $rate));
        }

        return $basisPoints;
    }
}
