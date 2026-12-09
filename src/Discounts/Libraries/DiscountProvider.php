<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Libraries;

use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Discounts\Config\Discounts as DiscountsConfig;
use IgniterShop\Discounts\Contracts\StackingPolicyInterface;
use IgniterShop\Discounts\Data\DiscountRule;
use IgniterShop\Discounts\Services\DiscountRules;
use IgniterShop\Discounts\Services\DiscountUsage;

/**
 * The discount step of CartCalculator (selected in the Cart config by the
 * domain's Registrar):
 *
 *  1. the cart's coupon code, when it has one, is looked up and checked;
 *     if it gives nothing the reason is returned as the coupon error
 *  2. every automatic rule in force is checked the same way
 *  3. each candidate is computed alone on the whole cart, and the stacking
 *     policy picks which apply (default: one, the coupon first)
 *  4. the chosen ones are applied in order, each on what the previous ones
 *     left of the lines and the shipping price
 *
 * The customer's history (per-customer limit, first order only) is checked
 * when the e-mail or user is known; at order placement it always is, and
 * redeem() checks it again under a row lock.
 */
class DiscountProvider implements DiscountProviderInterface
{
    private readonly DiscountRules $rules;
    private readonly DiscountUsage $usage;
    private readonly StackingPolicyInterface $policy;
    private readonly DiscountsConfig $config;

    public function __construct(
        ?DiscountRules $rules = null,
        ?DiscountUsage $usage = null,
        ?StackingPolicyInterface $policy = null,
        ?DiscountsConfig $config = null,
        private readonly ?DateTimeInterface $now = null,
    ) {
        $this->config = $config ?? config(DiscountsConfig::class);
        $this->rules  = $rules ?? new DiscountRules();
        $this->usage  = $usage ?? new DiscountUsage();
        $this->policy = $policy ?? new ($this->config->stackingPolicy)();
    }

    public function apply(DiscountContext $context): DiscountResult
    {
        $now        = $this->now ?? Time::now();
        $categories = $this->rules->productCategories(array_map(static fn (CartLine $line): int => $line->productId, $context->lines));
        $mtm        = $this->config->discountMadeToMeasure;

        $coupon      = null;
        $couponError = null;

        if ($context->couponCode !== null) {
            $rule = $this->rules->byCode($context->couponCode);
            $key  = $rule instanceof DiscountRule ? $this->issue($rule, $context, $now, $categories) : 'invalid';

            if ($key !== null || ! $rule instanceof DiscountRule) {
                $couponError = self::message($key, $rule);
            } else {
                $coupon = $rule;
            }
        }

        /** @var array<int, DiscountRule> $byId */
        $byId      = $coupon instanceof DiscountRule ? [$coupon->id => $coupon] : [];
        $automatic = [];

        foreach ($this->rules->automatic($now) as $rule) {
            if ($this->issue($rule, $context, $now, $categories) === null) {
                $byId[$rule->id] = $rule;
                $automatic[]     = $rule->applyTo($context->lines, $categories, $mtm, [], $context->shippingGross);
            }
        }

        $selected = $this->policy->select(
            $automatic,
            $coupon?->applyTo($context->lines, $categories, $mtm, [], $context->shippingGross),
        );

        $left = [];

        foreach ($context->lines as $line) {
            $left[$line->itemId] = $line->lineTotalGross;
        }

        $shippingLeft = $context->shippingGross;
        $applied      = [];

        foreach ($selected as $candidate) {
            $rule = $candidate->id !== null ? ($byId[$candidate->id] ?? null) : null;

            if (! $rule instanceof DiscountRule) {
                continue;
            }

            $discount = $rule->applyTo($context->lines, $categories, $mtm, $left, $shippingLeft);

            foreach ($discount->lineAmounts as $itemId => $amount) {
                $left[$itemId] -= $amount;
            }

            $shippingLeft -= $discount->shippingGross;
            $applied[] = $discount;
        }

        return new DiscountResult($applied, $couponError);
    }

    public function redeem(DiscountResult $result, int $orderId, DiscountContext $context): void
    {
        $this->usage->redeem($result, $orderId, $context);
    }

    /**
     * The first reason the rule cannot apply, a key of `Discounts.errors`.
     *
     * @param array<int, list<int>> $categories
     */
    private function issue(DiscountRule $rule, DiscountContext $context, DateTimeInterface $now, array $categories): ?string
    {
        $issue = $rule->issue($context, $now, $categories, $this->config->discountMadeToMeasure);

        if ($issue !== null) {
            return $issue;
        }

        if ($rule->usageLimitPerCustomer !== null && $this->usage->customerUses($rule->id, $context->email, $context->userId) >= $rule->usageLimitPerCustomer) {
            return 'alreadyUsed';
        }

        if ($rule->firstOrderOnly && $this->usage->hasOrders($context->email, $context->userId)) {
            return 'firstOrderOnly';
        }

        return null;
    }

    private static function message(string $key, ?DiscountRule $rule): string
    {
        if ($key === 'minimum' && $rule instanceof DiscountRule) {
            helper('money');

            return lang('Discounts.errors.minimum', [format_money((int) $rule->minGoodsGross)]);
        }

        return lang('Discounts.errors.' . $key);
    }
}
