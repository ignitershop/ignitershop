<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Catalog\Libraries\Money;

/**
 * Facet filters of a product listing, read from the query string:
 * `category[]`, `value[]` (option value ids such as sizes), `price_min`
 * and `price_max` (euros, compared with the cheapest variant) and
 * `in_stock=1`. Anything malformed is ignored.
 *
 * @internal
 */
final readonly class ProductFilters
{
    /**
     * Most ids accepted per list; more is not a real request.
     */
    public const int MAX_IDS = 50;

    /**
     * @param list<int> $categoryIds
     * @param list<int> $valueIds    option value ids
     * @param int|null  $priceMin    cents
     * @param int|null  $priceMax    cents
     */
    public function __construct(
        public array $categoryIds = [],
        public array $valueIds = [],
        public ?int $priceMin = null,
        public ?int $priceMax = null,
        public bool $inStock = false,
    ) {
    }

    /**
     * @param array<string, mixed> $query the GET parameters
     */
    public static function fromQuery(array $query): self
    {
        $priceMin = self::cents($query['price_min'] ?? null);
        $priceMax = self::cents($query['price_max'] ?? null);

        if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
            [$priceMin, $priceMax] = [$priceMax, $priceMin];
        }

        return new self(
            self::ids($query['category'] ?? null),
            self::ids($query['value'] ?? null),
            $priceMin,
            $priceMax,
            ($query['in_stock'] ?? null) === '1',
        );
    }

    public function isEmpty(): bool
    {
        return $this->categoryIds === [] && $this->valueIds === [] && $this->priceMin === null && $this->priceMax === null && ! $this->inStock;
    }

    /**
     * The filters as query parameters, for links that keep them.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        $query = [];

        if ($this->categoryIds !== []) {
            $query['category'] = $this->categoryIds;
        }

        if ($this->valueIds !== []) {
            $query['value'] = $this->valueIds;
        }

        if ($this->priceMin !== null) {
            $query['price_min'] = Money::toEuros($this->priceMin);
        }

        if ($this->priceMax !== null) {
            $query['price_max'] = Money::toEuros($this->priceMax);
        }

        if ($this->inStock) {
            $query['in_stock'] = '1';
        }

        return $query;
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        if (! is_array($value)) {
            $value = [$value];
        }

        $ids = [];

        foreach ($value as $id) {
            if (is_string($id) && preg_match('/^[1-9]\d{0,9}$/', $id) === 1 && (int) $id <= 4294967295) {
                $ids[] = (int) $id;
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return array_slice($ids, 0, self::MAX_IDS);
    }

    private static function cents(mixed $value): ?int
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || ! Money::isValidEuros($value)) {
            return null;
        }

        return Money::toCents($value);
    }
}
