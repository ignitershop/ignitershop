<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Contracts\InquiryLineProviderInterface;
use IgniterShop\Cart\Data\CartLineInput;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Enums\InquiryStatus;
use IgniterShop\Inquiries\Models\InquiryModel;
use Override;

/**
 * Prices the quote lines of a cart from the quotes themselves, every time:
 * the quoted unit price and tax class, the quoted quantity (whatever the
 * cart row says), the product name, the type's line description and what
 * the line is personalised with, if the type has anything
 * (CartLine::$personalization, copied to the order line).
 * Nothing on the cart or from the browser can change the price.
 *
 * A line can be bought only while its quote is accepted, still valid and
 * not ordered yet; otherwise it shows as unavailable and checkout refuses
 * the cart. Registered as Cart::$inquiryLineProvider.
 */
class InquiryCartLines implements InquiryLineProviderInterface
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, private readonly ?Time $now = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @param list<array{itemId: int, inquiryId: int, quantity: int}> $items
     *
     * @return list<CartLineInput>
     */
    #[Override]
    public function lines(array $items, string $locale): array
    {
        $ids       = array_values(array_unique(array_map(static fn (array $item): int => $item['inquiryId'], $items)));
        $inquiries = model(InquiryModel::class, false)->byIds($ids);
        $ordered   = $this->ordered($ids);
        $names     = $this->productNames($inquiries, $locale);
        $lines     = [];

        foreach ($items as $item) {
            $inquiry = $inquiries[$item['inquiryId']] ?? null;

            if (! $inquiry instanceof Inquiry) {
                continue;
            }

            $lines[] = new CartLineInput(
                itemId: $item['itemId'],
                variantId: null,
                productId: (int) $inquiry->product_id,
                sku: $inquiry->number,
                name: $names[(int) $inquiry->product_id] ?? ($inquiry->product_name ?? $inquiry->text('lineName', [], $locale)),
                variantLabel: $inquiry->lineDescription($locale),
                quantity: $inquiry->quantity,
                unitPriceGross: (int) $inquiry->price_gross,
                weightGrams: 0,
                taxClassId: (int) $inquiry->tax_class_id,
                purchasable: $this->purchasable($inquiry, isset($ordered[$inquiry->id])),
                inquiryId: $inquiry->id,
                // The confirmed production time; not madeToOrder, which would change the line's stock handling
                leadTimeDays: $inquiry->production_days,
                personalization: $inquiry->personalization($locale),
            );
        }

        return $lines;
    }

    private function purchasable(Inquiry $inquiry, bool $ordered): bool
    {
        return $inquiry->status() === InquiryStatus::Accepted
            && $inquiry->hasQuote()
            && (int) $inquiry->tax_class_id > 0
            && $inquiry->isValidOn($this->now)
            && ! $inquiry->isOrdered()
            && ! $ordered;
    }

    /**
     * Inquiries already on an order line.
     *
     * @param list<int> $ids
     *
     * @return array<int, true>
     */
    private function ordered(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('order_items')
            ->select('inquiry_id')
            ->whereIn('inquiry_id', $ids)
            ->get()
            ->getResultArray();

        return array_fill_keys(array_map(static fn (array $row): int => (int) $row['inquiry_id'], $rows), true);
    }

    /**
     * Product names in the cart's locale, falling back to the default one.
     *
     * @param array<int, Inquiry> $inquiries
     *
     * @return array<int, string>
     */
    private function productNames(array $inquiries, string $locale): array
    {
        $productIds = array_values(array_unique(array_filter(array_map(static fn (Inquiry $inquiry): int => (int) $inquiry->product_id, $inquiries))));

        if ($productIds === []) {
            return [];
        }

        $default = config('App')->defaultLocale;
        $rows    = $this->db->table('product_translations')
            ->select('product_id, locale, name')
            ->whereIn('product_id', $productIds)
            ->whereIn('locale', array_values(array_unique([$locale, $default])))
            ->get()
            ->getResultArray();
        $names = [];

        foreach ($rows as $row) {
            $id = (int) $row['product_id'];

            if (! isset($names[$id]) || $row['locale'] === $locale) {
                $names[$id] = (string) $row['name'];
            }
        }

        return $names;
    }
}
