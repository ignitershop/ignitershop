<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Shop\Enums\StockState;

/**
 * @internal
 */
final readonly class VariantView
{
    /**
     * @param string                                                          $label        option values, e.g. "Size: M", or the SKU when it has none
     * @param list<array{min: int, price: PriceTag}>                          $tiers        quantity prices, lowest quantity first
     * @param list<array{option: string, value: string, swatch: string|null}> $options      option values, in the options' order
     * @param int|null                                                        $leadTimeDays a made-to-order variant's lead time, working days
     * @param bool                                                            $personalized needs personalisation before buying (Availability::Personalized), never added to the cart directly
     */
    public function __construct(
        public int $id,
        public string $sku,
        public string $label,
        public PriceTag $price,
        public StockState $stock,
        public array $tiers = [],
        public ?string $gtin = null,
        public array $options = [],
        public ?int $leadTimeDays = null,
        public bool $personalized = false,
    ) {
    }

    /**
     * What the customer is told: "In stock", or "Made to order – ships
     * within 10 working days".
     */
    public function stockLabel(): string
    {
        return $this->stock->label($this->leadTimeDays);
    }

    /**
     * The quantity ranges with their price per piece, the base price first:
     * 1–49, 50–99, 100 and more (to is null).
     *
     * @return list<array{from: int, to: int|null, amount: int}>
     */
    public function tierRows(): array
    {
        if ($this->tiers === []) {
            return [];
        }

        $rows = [['from' => 1, 'to' => $this->tiers[0]['min'] - 1, 'amount' => self::shownAmount($this->price)]];

        foreach ($this->tiers as $index => $tier) {
            $next   = $this->tiers[$index + 1] ?? null;
            $rows[] = ['from' => $tier['min'], 'to' => $next === null ? null : $next['min'] - 1, 'amount' => self::shownAmount($tier['price'])];
        }

        return $rows;
    }

    /**
     * The price shown per piece at a quantity: with VAT, or without it in a
     * section for businesses. Cents.
     */
    public static function shownAmount(PriceTag $price): int
    {
        return $price->showsNet() ? (int) $price->priceNet : $price->priceGross;
    }
}
