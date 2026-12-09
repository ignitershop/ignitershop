<?php

declare(strict_types=1);

namespace Tests\Unit\Discounts;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Discounts\Data\DiscountRule;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Discounts\Libraries\BestSingleDiscount;
use IgniterShop\Discounts\Libraries\DiscountMath;
use IgniterShop\Shipping\Data\CartSummary;

/**
 * @internal
 */
final class DiscountMathTest extends CIUnitTestCase
{
    public function testPercentageIsRoundedOnceAndSplitWithoutLosingACent(): void
    {
        // 10 % of 3 × 333 = 99.9 → 100, spread 34 + 33 + 33.
        $amounts = DiscountMath::amounts(DiscountType::Percentage, 1000, [1 => 333, 2 => 333, 3 => 333], 490);

        $this->assertSame([1 => 34, 2 => 33, 3 => 33], $amounts['lines']);
        $this->assertSame(0, $amounts['shipping']);
    }

    public function testFixedAmountIsCappedAtTheEligibleGoods(): void
    {
        $amounts = DiscountMath::amounts(DiscountType::FixedAmount, 50_000, [1 => 1000, 2 => 250], 0);

        $this->assertSame([1 => 1000, 2 => 250], $amounts['lines']);
    }

    public function testFixedAmountFollowsTheLineValues(): void
    {
        $amounts = DiscountMath::amounts(DiscountType::FixedAmount, 1000, [1 => 3000, 2 => 1000, 3 => 0], 0);

        $this->assertSame([1 => 750, 2 => 250], $amounts['lines']);
        $this->assertSame(1000, array_sum($amounts['lines']));
    }

    public function testHundredPercentNeverGoesBelowZero(): void
    {
        $amounts = DiscountMath::amounts(DiscountType::Percentage, 10_000, [1 => 999, 2 => 1], 0);

        $this->assertSame([1 => 999, 2 => 1], $amounts['lines']);
    }

    public function testFreeShippingTakesTheShippingOnly(): void
    {
        $amounts = DiscountMath::amounts(DiscountType::FreeShipping, 0, [1 => 5000], 390);

        $this->assertSame([], $amounts['lines']);
        $this->assertSame(390, $amounts['shipping']);
    }

    public function testPercentParsing(): void
    {
        $this->assertSame(1000, DiscountMath::percentToBasisPoints('10'));
        $this->assertSame(1250, DiscountMath::percentToBasisPoints('12,5'));
        $this->assertSame(1, DiscountMath::percentToBasisPoints('0.01'));
        $this->assertSame(10000, DiscountMath::percentToBasisPoints('100'));
        $this->assertNull(DiscountMath::percentToBasisPoints('0'));
        $this->assertNull(DiscountMath::percentToBasisPoints('100.01'));
        $this->assertNull(DiscountMath::percentToBasisPoints('1.234'));
        $this->assertNull(DiscountMath::percentToBasisPoints('-5'));
        $this->assertSame('12,5', DiscountMath::basisPointsToPercent(1250));
        $this->assertSame('10', DiscountMath::basisPointsToPercent(1000));
    }

    public function testMadeToMeasureLinesAreExcludedUnlessAllowed(): void
    {
        $rule  = $this->rule(DiscountType::Percentage, 1000);
        $lines = [$this->line(1, 10, 1000), $this->line(2, 11, 5000, inquiryId: 7)];

        $this->assertSame([1], array_map(static fn (CartLine $line): int => $line->itemId, $rule->eligibleLines($lines, [], false)));
        $this->assertCount(2, $rule->eligibleLines($lines, [], true));

        $applied = $rule->applyTo($lines, [], false, [], 0);
        $this->assertSame([1 => 100], $applied->lineAmounts);
    }

    public function testScopeByProductsAndCategories(): void
    {
        $lines = [$this->line(1, 10, 1000), $this->line(2, 11, 2000), $this->line(3, 12, 3000)];

        $products = $this->rule(DiscountType::FixedAmount, 500, scope: DiscountScope::Products, productIds: [11]);
        $this->assertSame([2 => 500], $products->applyTo($lines, [], false, [], 0)->lineAmounts);

        $categories = $this->rule(DiscountType::Percentage, 1000, scope: DiscountScope::Categories, categoryIds: [5, 6]);
        $this->assertSame([1 => 100, 3 => 300], $categories->applyTo($lines, [10 => [6], 11 => [9], 12 => [5]], false, [], 0)->lineAmounts);
    }

    public function testDiscountsMadeOfWhatIsLeft(): void
    {
        $rule = $this->rule(DiscountType::FixedAmount, 1000);

        $this->assertSame([1 => 300], $rule->applyTo([$this->line(1, 10, 1000)], [], false, [1 => 300], 0)->lineAmounts);
    }

    public function testConditions(): void
    {
        $now     = Time::parse('2026-12-10 12:00:00');
        $context = $this->context([$this->line(1, 10, 2000)]);

        $this->assertNull($this->rule(DiscountType::Percentage, 1000)->issue($context, $now, [], false));
        $this->assertSame('invalid', $this->rule(DiscountType::Percentage, 1000, isActive: false)->issue($context, $now, [], false));
        $this->assertSame('invalid', $this->rule(DiscountType::Percentage, 1000, startsAt: Time::parse('2026-12-11 00:00:00'))->issue($context, $now, [], false));
        $this->assertSame('expired', $this->rule(DiscountType::Percentage, 1000, endsAt: Time::parse('2026-12-10 12:00:00'))->issue($context, $now, [], false));
        $this->assertSame('usedUp', $this->rule(DiscountType::Percentage, 1000, usageLimit: 3, usedCount: 3)->issue($context, $now, [], false));
        $this->assertSame('loginRequired', $this->rule(DiscountType::Percentage, 1000, loggedInOnly: true)->issue($context, $now, [], false));
        $this->assertSame('minimum', $this->rule(DiscountType::Percentage, 1000, minGoodsGross: 2001)->issue($context, $now, [], false));
        $this->assertNull($this->rule(DiscountType::Percentage, 1000, minGoodsGross: 2000)->issue($context, $now, [], false));
        $this->assertSame('notApplicable', $this->rule(DiscountType::Percentage, 1000, scope: DiscountScope::Products, productIds: [99])->issue($context, $now, [], false));
    }

    public function testBestSingleDiscount(): void
    {
        $policy = new BestSingleDiscount();
        $small  = new AppliedDiscount(1, 'Small', null, 'percentage', [1 => 100]);
        $big    = new AppliedDiscount(2, 'Big', null, 'free_shipping', [], 490);
        $coupon = new AppliedDiscount(3, 'Coupon', 'CODE', 'percentage', [1 => 50]);

        $this->assertSame([$big], $policy->select([$small, $big], null));
        $this->assertSame([$coupon], $policy->select([$small, $big], $coupon));
        $this->assertSame([], $policy->select([new AppliedDiscount(4, 'Zero', null, 'free_shipping')], null));
    }

    /**
     * @param list<int> $productIds
     * @param list<int> $categoryIds
     */
    private function rule(
        DiscountType $type,
        int $value,
        DiscountScope $scope = DiscountScope::Order,
        array $productIds = [],
        array $categoryIds = [],
        ?int $minGoodsGross = null,
        ?Time $startsAt = null,
        ?Time $endsAt = null,
        ?int $usageLimit = null,
        int $usedCount = 0,
        bool $loggedInOnly = false,
        bool $isActive = true,
    ): DiscountRule {
        return new DiscountRule(1, 'Rule', null, $type, $value, $scope, $productIds, $categoryIds, $minGoodsGross, $startsAt, $endsAt, $usageLimit, $usedCount, null, false, $loggedInOnly, $isActive);
    }

    private function line(int $itemId, int $productId, int $gross, ?int $inquiryId = null): CartLine
    {
        return new CartLine($itemId, $inquiryId === null ? $itemId : null, $productId, 'SKU-' . $itemId, 'Item', null, 1, $gross, $gross, '23.00', 0, 0, 99, null, $inquiryId);
    }

    /**
     * @param list<CartLine> $lines
     */
    private function context(array $lines): DiscountContext
    {
        $subtotal = array_sum(array_map(static fn (CartLine $line): int => $line->lineTotalGross, $lines));

        return new DiscountContext($lines, new CartSummary($subtotal, 0, count($lines), 'SK'));
    }
}
