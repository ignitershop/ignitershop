<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Libraries;

use CodeIgniter\Database\BaseBuilder;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;
use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Models\DiscountModel;

/**
 * Discounts in the admin's global search: by coupon code (an exact code
 * first) or by name in any language. Every word of the query has to match
 * the code or the name.
 */
class DiscountSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'discounts.manage';
    }

    public function search(string $query, int $limit): array
    {
        /** @var list<Discount> $exact */
        $exact = model(DiscountModel::class, false)->withAllTranslations()
            ->where('discounts.code', strtoupper($query))
            ->findAll(1);
        $ids = array_map(static fn (Discount $discount): int => (int) $discount->id, $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = model(DiscountModel::class, false)->withAllTranslations();

        foreach (SearchTerm::words($query) as $word) {
            $like = SearchTerm::like($word);

            $rest->groupStart()
                ->like('discounts.code', SearchTerm::like(strtoupper($word)))
                ->orWhereIn('discounts.id', static fn (BaseBuilder $names): BaseBuilder => $names
                    ->select('discount_id')
                    ->from('discount_translations')
                    ->like('name', $like))
                ->groupEnd();
        }

        if ($ids !== []) {
            $rest->whereNotIn('discounts.id', $ids);
        }

        /** @var list<Discount> $found */
        $found = $rest->orderBy('discounts.id', 'DESC')->findAll($limit - count($exact));

        return array_map($this->result(...), [...$exact, ...$found]);
    }

    private function result(Discount $discount): AdminSearchResult
    {
        $code = $discount->code;

        return new AdminSearchResult(
            group: lang('Discounts.admin.nav'),
            title: $discount->name(),
            url: url_to('admin-discount-edit', (int) $discount->id),
            subtitle: implode(' · ', [
                is_string($code) && $code !== '' ? $code : lang('Discounts.admin.automatic'),
                $discount->valueLabel(),
                lang('Discounts.admin.statuses.' . $discount->status()),
            ]),
            icon: 'discount',
        );
    }
}
