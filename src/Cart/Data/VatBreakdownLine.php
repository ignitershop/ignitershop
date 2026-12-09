<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

/**
 * Gross and VAT of everything taxed at one rate, in cents.
 */
final readonly class VatBreakdownLine
{
    /**
     * @param string $rate e.g. "23.00"
     */
    public function __construct(
        public string $rate,
        public int $grossCents,
        public int $vatCents,
    ) {
    }

    public function netCents(): int
    {
        return $this->grossCents - $this->vatCents;
    }

    /**
     * @return array{rate: string, gross: int, net: int, vat: int}
     */
    public function toArray(): array
    {
        return [
            'rate'  => $this->rate,
            'gross' => $this->grossCents,
            'net'   => $this->netCents(),
            'vat'   => $this->vatCents,
        ];
    }
}
