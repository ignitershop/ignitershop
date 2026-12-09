<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Tax\Services\TaxService;

/**
 * How the storefront shows prices: the Omnibus line of a discount, and
 * prices without VAT for products in a section for businesses.
 *
 * @internal
 */
final readonly class StorefrontPrices
{
    private PriceHistoryService $history;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(private VisibleCategoryTree $categories, ?PriceHistoryService $history = null, ?BaseConnection $db = null)
    {
        $this->history = $history ?? new PriceHistoryService();
        $this->db      = $db ?? Database::connect();
    }

    /**
     * Omnibus: a discount always comes with the lowest price of the 30
     * days before it. One query for all the discounted variants given;
     * pass the result to tag() or tagWithNet().
     *
     * @param list<ProductVariant> $variants
     *
     * @return array<int, int> variant id => cents
     */
    public function lowestPrices(array $variants): array
    {
        $discounted = [];

        foreach ($variants as $variant) {
            if ($variant->isDiscounted()) {
                $discounted[] = $variant->id;
            }
        }

        return $discounted === [] ? [] : $this->history->lowestPricesBeforeCurrent($discounted);
    }

    /**
     * The variant's price tag. A discounted variant with no price history
     * before the discount (new on the market) has had no other price, so
     * its lowest price is the current one.
     *
     * @param array<int, int> $lowestPrices from lowestPrices()
     */
    public function tag(ProductVariant $variant, array $lowestPrices): PriceTag
    {
        if (! $variant->isDiscounted()) {
            return new PriceTag($variant->price_gross);
        }

        return new PriceTag(
            $variant->price_gross,
            $variant->compare_at_price_gross,
            $lowestPrices[$variant->id] ?? $variant->price_gross,
        );
    }

    /**
     * The variant's price tag, without VAT at this rate when one is given.
     *
     * @param array<int, int> $lowestPrices from lowestPrices()
     */
    public function tagWithNet(ProductVariant $variant, ?string $netRate, array $lowestPrices): PriceTag
    {
        $tag = $this->tag($variant, $lowestPrices);

        return $netRate === null ? $tag : $tag->withNet($netRate);
    }

    /**
     * VAT rates of the products whose prices are shown without VAT: those
     * whose main category (the first visible one) lies in a section for
     * businesses. product id => rate, e.g. "23.00".
     *
     * @param list<int> $productIds
     *
     * @return array<int, string>
     */
    public function netRates(array $productIds): array
    {
        $this->categories->all();

        // A seller who is not a VAT payer has no VAT to leave out
        if ($productIds === [] || ! (new VatMode())->isVatPayer() || ! $this->categories->hasBusinessSections()) {
            return [];
        }

        $business = $this->categories->inBusinessSections($productIds);

        if ($business === []) {
            return [];
        }

        $rates = [];
        $tax   = new TaxService();

        foreach ($this->db->table('products')->select('id, tax_class_id')->whereIn('id', $business)->get()->getResultArray() as $row) {
            $rates[(int) $row['id']] = $tax->rateFor((int) $row['tax_class_id']);
        }

        return $rates;
    }
}
