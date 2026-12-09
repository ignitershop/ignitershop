<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Quantity prices: from a number of pieces on, a variant costs less per
 * piece (e.g. 1–49 pcs 0,96 €, from 50 pcs 0,90 €, from 100 pcs 0,85 €).
 * The cart prices a line by its quantity with unitPrice(), and nextTier()
 * tells the customer what buying more would cost.
 *
 * @internal
 */
final readonly class PriceTiers
{
    use RunsInTransaction;

    /**
     * Most tiers per variant.
     */
    public const int MAX_TIERS = 10;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Tiers of the variants, lowest quantity first.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, list<array{min: int, price: int}>> variant id => tiers
     */
    public function forVariants(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $tiers = [];

        foreach ($this->db->table('product_variant_price_tiers')->whereIn('variant_id', $variantIds)->orderBy('min_quantity', 'ASC')->get()->getResultArray() as $row) {
            $tiers[(int) $row['variant_id']][] = ['min' => (int) $row['min_quantity'], 'price' => (int) $row['price_gross']];
        }

        return $tiers;
    }

    /**
     * The price per piece for a quantity: the tier with the highest
     * minimum it reaches, otherwise the base price.
     *
     * @param list<array{min: int, price: int}> $tiers lowest quantity first
     */
    public static function unitPrice(int $basePrice, array $tiers, int $quantity): int
    {
        $price = $basePrice;

        foreach ($tiers as $tier) {
            if ($quantity >= $tier['min']) {
                $price = $tier['price'];
            }
        }

        return $price;
    }

    /**
     * The next cheaper tier above a quantity, if any.
     *
     * @param list<array{min: int, price: int}> $tiers lowest quantity first
     *
     * @return array{min: int, price: int}|null
     */
    public static function nextTier(array $tiers, int $quantity): ?array
    {
        foreach ($tiers as $tier) {
            if ($tier['min'] > $quantity) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * Replaces a variant's tiers. Each starts at 2 pieces or more, no two
     * start at the same quantity, and the price is above zero.
     *
     * @param list<array{min: int, price: int}> $tiers
     *
     * @throws CatalogValidationException
     */
    public function save(int $variantId, array $tiers): void
    {
        $seen = [];

        foreach ($tiers as $index => $tier) {
            $key = 'tiers.' . $index;

            if ($tier['min'] < 2) {
                throw CatalogValidationException::withErrors([$key . '.min' => lang('Catalog.tiers.errors.min')]);
            }

            if ($tier['price'] < 1) {
                throw CatalogValidationException::withErrors([$key . '.price' => lang('Catalog.tiers.errors.price')]);
            }

            if (isset($seen[$tier['min']])) {
                throw CatalogValidationException::withErrors([$key . '.min' => lang('Catalog.tiers.errors.duplicate', [$tier['min']])]);
            }

            $seen[$tier['min']] = true;
        }

        if (count($tiers) > self::MAX_TIERS) {
            throw CatalogValidationException::withErrors(['tiers' => lang('Catalog.tiers.errors.tooMany', [self::MAX_TIERS])]);
        }

        usort($tiers, static fn (array $a, array $b): int => $a['min'] <=> $b['min']);
        $now = Time::now()->toDateTimeString();

        $this->transaction($this->db, function () use ($variantId, $tiers, $now): void {
            $this->db->table('product_variant_price_tiers')->where('variant_id', $variantId)->delete();

            if ($tiers !== []) {
                $this->db->table('product_variant_price_tiers')->insertBatch(array_map(static fn (array $tier): array => [
                    'variant_id'   => $variantId,
                    'min_quantity' => $tier['min'],
                    'price_gross'  => $tier['price'],
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ], $tiers));
            }
        });
    }
}
