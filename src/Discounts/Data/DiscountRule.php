<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Data;

use DateTimeInterface;
use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Discounts\Libraries\DiscountMath;

/**
 * A discount rule as the cart sees it: the stored rule with its name in
 * the current locale and its targets resolved (categories include every
 * category below them). Pure: no database access.
 */
final readonly class DiscountRule
{
    /**
     * @param list<int> $productIds  products of a `products` scope
     * @param list<int> $categoryIds categories of a `categories` scope, with their descendants
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $code,
        public DiscountType $type,
        public int $value,
        public DiscountScope $scope = DiscountScope::Order,
        public array $productIds = [],
        public array $categoryIds = [],
        public ?int $minGoodsGross = null,
        public ?DateTimeInterface $startsAt = null,
        public ?DateTimeInterface $endsAt = null,
        public ?int $usageLimit = null,
        public int $usedCount = 0,
        public ?int $usageLimitPerCustomer = null,
        public bool $firstOrderOnly = false,
        public bool $loggedInOnly = false,
        public bool $isActive = true,
    ) {
    }

    /**
     * Why the rule cannot apply to the cart, leaving the customer's order
     * history aside (DiscountUsage checks that): a key of
     * `Discounts.errors`, or null when it can apply.
     *
     * @param array<int, list<int>> $productCategories product id => its category ids
     */
    public function issue(DiscountContext $context, DateTimeInterface $now, array $productCategories, bool $discountMadeToMeasure): ?string
    {
        return match (true) {
            ! $this->isActive, $this->startsAt !== null && $now < $this->startsAt                    => 'invalid',
            $this->endsAt !== null && $now >= $this->endsAt                                          => 'expired',
            $this->usageLimit !== null && $this->usedCount >= $this->usageLimit                      => 'usedUp',
            $this->loggedInOnly && $context->userId === null                                         => 'loginRequired',
            $this->minGoodsGross !== null && $context->summary->subtotalGross < $this->minGoodsGross => 'minimum',
            $this->eligibleLines($context->lines, $productCategories, $discountMadeToMeasure) === [] => 'notApplicable',
            default                                                                                  => null,
        };
    }

    /**
     * The lines the rule applies to.
     *
     * @param list<CartLine>        $lines
     * @param array<int, list<int>> $productCategories product id => its category ids
     *
     * @return list<CartLine>
     */
    public function eligibleLines(array $lines, array $productCategories, bool $discountMadeToMeasure): array
    {
        return array_values(array_filter($lines, fn (CartLine $line): bool => ($discountMadeToMeasure || ! $line->isInquiry())
            && match ($this->scope) {
                DiscountScope::Order      => true,
                DiscountScope::Products   => in_array($line->productId, $this->productIds, true),
                DiscountScope::Categories => array_intersect($productCategories[$line->productId] ?? [], $this->categoryIds) !== [],
            }));
    }

    /**
     * The discount on what is left of the cart after earlier discounts.
     *
     * @param list<CartLine>        $lines
     * @param array<int, list<int>> $productCategories
     * @param array<int, int>       $left              cart item id => gross cents left on the line
     */
    public function applyTo(array $lines, array $productCategories, bool $discountMadeToMeasure, array $left, int $shippingLeft): AppliedDiscount
    {
        $eligible = [];

        foreach ($this->eligibleLines($lines, $productCategories, $discountMadeToMeasure) as $line) {
            $eligible[$line->itemId] = $left[$line->itemId] ?? $line->lineTotalGross;
        }

        $amounts = DiscountMath::amounts($this->type, $this->value, $eligible, $shippingLeft);

        return new AppliedDiscount($this->id, $this->name, $this->code, $this->type->value, $amounts['lines'], $amounts['shipping']);
    }
}
