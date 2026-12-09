<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Catalog\Libraries\LowestPriorPrice;
use IgniterShop\Catalog\Models\PriceHistoryModel;

/**
 * Omnibus (EU 2019/2161) lookups over price_history.
 *
 * @internal
 */
final readonly class PriceHistoryService
{
    private PriceHistoryModel $history;

    public function __construct(?PriceHistoryModel $history = null)
    {
        $this->history = $history ?? model(PriceHistoryModel::class, false);
    }

    /**
     * The lowest price of a variant in the $days days before a moment.
     *
     * @return int|null cents, or null when the variant had no price then
     */
    public function lowestPriceBefore(int $variantId, DateTimeInterface $before, int $days = LowestPriorPrice::DAYS): ?int
    {
        $until = Time::createFromInstance($before);
        $from  = $until->subDays($days);

        return LowestPriorPrice::find($this->history->entriesForWindow($variantId, $from, $until), $until, $days);
    }

    /**
     * The price to show next to a discount: the lowest price in the
     * $days days before the current price took effect.
     */
    public function lowestPriceBeforeCurrent(int $variantId, int $days = LowestPriorPrice::DAYS): ?int
    {
        return $this->lowestPricesBeforeCurrent([$variantId], $days)[$variantId] ?? null;
    }

    /**
     * lowestPriceBeforeCurrent() for many variants in one query.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, int> variant id => cents; a variant with no price then is left out
     */
    public function lowestPricesBeforeCurrent(array $variantIds, int $days = LowestPriorPrice::DAYS): array
    {
        $lowest = [];

        foreach ($this->history->windowsBeforeCurrent($variantIds, $days) as $variantId => $window) {
            $price = LowestPriorPrice::find($window['entries'], $window['until'], $days);

            if ($price !== null) {
                $lowest[$variantId] = $price;
            }
        }

        return $lowest;
    }
}
