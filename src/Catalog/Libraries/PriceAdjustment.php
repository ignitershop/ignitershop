<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use InvalidArgumentException;

/**
 * A price change of the bulk action: up or down by a percentage or by a
 * fixed amount. Integer arithmetic only: a percentage is kept in basis
 * points (12,5 % = 1250), an amount in cents, and the result is rounded
 * half up to a whole cent. A price never drops below 1 cent and never
 * exceeds Money::MAX_CENTS.
 *
 * @internal
 */
final readonly class PriceAdjustment
{
    public const string PERCENT = 'percent';
    public const string AMOUNT  = 'amount';

    /**
     * The largest increase in percent.
     */
    public const int MAX_PERCENT = 1000;

    private const int WHOLE = 10_000;

    /**
     * @param int $value basis points for PERCENT, cents for AMOUNT; above zero
     */
    private function __construct(
        public string $unit,
        public bool $increase,
        public int $value,
    ) {
    }

    /**
     * From the bulk form: direction "increase" or "decrease", unit
     * "percent" or "amount", and the value as typed ("10", "12,5", "1,50").
     *
     * @throws InvalidArgumentException when the input makes no sense
     */
    public static function fromInput(string $direction, string $unit, string $value): self
    {
        if (! in_array($direction, ['increase', 'decrease'], true) || ! in_array($unit, [self::PERCENT, self::AMOUNT], true)) {
            throw new InvalidArgumentException('Unknown direction or unit.');
        }

        // Both are numbers with at most two decimals, the same as euros.
        $number = Money::toCents($value);

        if ($number < 1) {
            throw new InvalidArgumentException('The change must be above zero.');
        }

        $increase = $direction === 'increase';

        if ($unit === self::PERCENT && ($increase ? $number > self::MAX_PERCENT * 100 : $number >= self::WHOLE)) {
            throw new InvalidArgumentException('The percentage is out of range.');
        }

        return new self($unit, $increase, $number);
    }

    /**
     * The new price for a price in cents.
     */
    public function apply(int $cents): int
    {
        if ($this->unit === self::PERCENT) {
            $factor = $this->increase ? self::WHOLE + $this->value : self::WHOLE - $this->value;
            $new    = intdiv($cents * $factor + intdiv(self::WHOLE, 2), self::WHOLE);
        } else {
            $new = $this->increase ? $cents + $this->value : $cents - $this->value;
        }

        return min(Money::MAX_CENTS, max(1, $new));
    }
}
