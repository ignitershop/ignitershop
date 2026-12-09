<?php

declare(strict_types=1);

namespace Tests\Unit\Cart;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\CartLineInput;
use IgniterShop\Cart\Data\CartTotals;
use IgniterShop\Cart\Data\VatBreakdownLine;
use IgniterShop\Cart\Enums\LineIssue;
use IgniterShop\Cart\Libraries\CartLineReader;
use IgniterShop\Cart\Libraries\NoDiscount;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Services\ShippingService;
use IgniterShop\Tax\Services\TaxService;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Support\Cart\SpreadDiscount;

/**
 * @internal
 */
final class CartCalculatorTest extends CIUnitTestCase
{
    private const int STANDARD      = 1;
    private const int REDUCED       = 2;
    private const int SUPER_REDUCED = 3;

    public function testVatBreakdownWithMixedRates(): void
    {
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 2490, 2, self::STANDARD),
            $this->line(2, 999, 1, self::REDUCED),
            $this->line(3, 1050, 3, self::SUPER_REDUCED),
        ]);

        $this->assertSame(9129, $totals->subtotalGross);
        $this->assertSame(9129, $totals->totalGross);
        $this->assertSame([
            ['rate' => '23.00', 'gross' => 4980, 'net' => 4049, 'vat' => 931],
            ['rate' => '19.00', 'gross' => 999, 'net' => 839, 'vat' => 160],
            ['rate' => '5.00', 'gross' => 3150, 'net' => 3000, 'vat' => 150],
        ], $totals->vatBreakdownArray());
        $this->assertSame(931 + 160 + 150, $totals->totalVat);

        $this->assertSame('23.00', $totals->lines[0]->vatRate);
        $this->assertSame(4980, $totals->lines[0]->lineTotalGross);
        $this->assertSame(931, $totals->lines[0]->lineVat);
    }

    public function testVatIsRoundedPerLineNotOnTheTotal(): void
    {
        // 100 cents at 23 % hold 18.70 cents of VAT: 19 per line, 38 for two
        // lines, while the VAT of the 200 cent total would round to 37.
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 100, 1, self::STANDARD),
            $this->line(2, 100, 1, self::STANDARD),
        ]);

        $this->assertSame(19, $totals->lines[0]->lineVat);
        $this->assertSame(19, $totals->lines[1]->lineVat);
        $this->assertSame(38, $totals->totalVat);
        $this->assertCount(1, $totals->vatBreakdown);
    }

    #[DataProvider('provideShippingFreeFromThreshold')]
    public function testShippingFreeFromThreshold(int $subtotal, int $expectedShipping): void
    {
        $totals = $this->calculator()->calculateLines([$this->line(1, $subtotal, 1, self::STANDARD)], 'courier');

        $this->assertSame($expectedShipping, $totals->shippingGross);
        $this->assertSame('courier', $totals->shipping?->code);
        $this->assertSame($subtotal + $expectedShipping, $totals->totalGross);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideShippingFreeFromThreshold(): iterable
    {
        yield 'below threshold' => [5999, 490];

        yield 'at threshold' => [6000, 0];

        yield 'above threshold' => [7500, 0];
    }

    public function testUnavailableLinesDoNotCountTowardsFreeShipping(): void
    {
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 3000, 1, self::STANDARD),
            $this->line(2, 3000, 1, self::STANDARD, purchasable: false),
        ], 'courier');

        $this->assertSame(3000, $totals->subtotalGross);
        $this->assertSame(490, $totals->shippingGross);
        $this->assertCount(1, $totals->unavailableLines);
        $this->assertSame(LineIssue::Inactive, $totals->unavailableLines[0]->issue);
        $this->assertNull($totals->unavailableLines[0]->vatRate);
    }

    public function testCartSummaryIsBuiltFromTheLines(): void
    {
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 1000, 2, self::STANDARD, weight: 300),
            $this->line(2, 500, 3, self::REDUCED, weight: 100),
        ], countryCode: 'SK');

        $this->assertSame(3500, $totals->summary->subtotalGross);
        $this->assertSame(900, $totals->summary->weightGrams);
        $this->assertSame(5, $totals->summary->itemCount);
        $this->assertSame('SK', $totals->summary->countryCode);
    }

    public function testUnknownShippingMethodCostsNothingAndIsNotChosen(): void
    {
        $totals = $this->calculator()->calculateLines([$this->line(1, 1000, 1, self::STANDARD)], 'teleport');

        $this->assertNull($totals->shipping);
        $this->assertSame(0, $totals->shippingGross);
    }

    public function testPaymentFeeIsAddedAndTaxed(): void
    {
        $totals = $this->calculator()->calculateLines([$this->line(1, 2000, 1, self::STANDARD)], 'courier', 'cash_on_delivery');

        $this->assertSame(150, $totals->paymentFeeGross);
        $this->assertSame('cash_on_delivery', $totals->payment?->code);
        $this->assertSame(2000 + 490 + 150, $totals->totalGross);

        // Line, shipping and fee each rounded on their own at 23 %.
        $this->assertSame(374 + 92 + 28, $totals->totalVat);
        $this->assertSame([['rate' => '23.00', 'gross' => 2640, 'net' => 2146, 'vat' => 494]], $totals->vatBreakdownArray());
    }

    public function testShippingAndFeeAreSplitOverRatesInProportion(): void
    {
        // Three quarters of the goods at 23 %, one quarter at 5 %.
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 3000, 1, self::STANDARD),
            $this->line(2, 1000, 1, self::SUPER_REDUCED),
        ], 'courier', 'cash_on_delivery');

        $this->assertSame(4000 + 490 + 150, $totals->totalGross);

        [$standard, $superReduced] = $totals->vatBreakdown;

        // shipping 490 → 368 + 122 (largest remainder), fee 150 → 113 + 37
        $this->assertSame(3000 + 368 + 113, $standard->grossCents);
        $this->assertSame(1000 + 122 + 37, $superReduced->grossCents);
        $this->assertSame(561 + 69 + 21, $standard->vatCents);
        $this->assertSame(48 + 6 + 2, $superReduced->vatCents);
        $this->assertSame($totals->totalGross, $standard->grossCents + $superReduced->grossCents);
        $this->assertSame($totals->totalVat, $standard->vatCents + $superReduced->vatCents);
    }

    public function testDiscountStepReducesTotalAndVat(): void
    {
        $discounts = new SpreadDiscount(1230);

        $totals = $this->calculator($discounts)->calculateLines([$this->line(1, 12300, 1, self::STANDARD)], couponCode: 'WELCOME', email: 'a@example.com', userId: 7);

        $this->assertSame('WELCOME', $discounts->context->couponCode);
        $this->assertSame('a@example.com', $discounts->context->email);
        $this->assertSame(7, $discounts->context->userId);
        $this->assertSame(1230, $totals->discountGross);
        $this->assertSame(1230, $totals->lines[0]->discountGross);
        $this->assertSame(11070, $totals->totalGross);
        $this->assertSame(2300 - 230, $totals->totalVat);
        $this->assertSame([['rate' => '23.00', 'gross' => 1230, 'vat' => 230]], $totals->discounts[0]['rates']);
    }

    public function testDiscountNeverExceedsALine(): void
    {
        $discounts = new SpreadDiscount(lineAmounts: [1 => 1_000_000, 2 => -50, 99 => 500]);

        $totals = $this->calculator($discounts)->calculateLines([$this->line(1, 1000, 1, self::STANDARD), $this->line(2, 500, 1, self::STANDARD)]);

        $this->assertSame(1000, $totals->discountGross);
        $this->assertSame(500, $totals->totalGross);
        $this->assertSame([1000, 0], array_map(static fn (CartLine $line): int => $line->discountGross, $totals->lines));
    }

    public function testDiscountFollowsTheRatesOfTheDiscountedLines(): void
    {
        // Only the 5 % line is discounted; the 23 % line keeps its full VAT.
        $discounts = new SpreadDiscount(lineAmounts: [2 => 210]);

        $totals = $this->calculator($discounts)->calculateLines([
            $this->line(1, 3000, 1, self::STANDARD),
            $this->line(2, 1050, 1, self::SUPER_REDUCED),
        ]);

        [$standard, $superReduced] = $totals->vatBreakdown;
        $this->assertSame([3000, 561], [$standard->grossCents, $standard->vatCents]);
        $this->assertSame([840, 50 - 10], [$superReduced->grossCents, $superReduced->vatCents]);
        $this->assertSame($totals->totalGross, $standard->grossCents + $superReduced->grossCents);
        $this->assertSame($totals->totalVat, $standard->vatCents + $superReduced->vatCents);
    }

    public function testFreeShippingZeroesShippingOnly(): void
    {
        $discounts = new SpreadDiscount(shippingGross: 10_000);

        $totals = $this->calculator($discounts)->calculateLines([$this->line(1, 1000, 1, self::STANDARD)], 'courier', 'cash_on_delivery');

        $this->assertSame(0, $totals->shippingGross);
        $this->assertSame(490, $totals->shippingDiscountGross);
        $this->assertSame(0, $totals->discountGross);
        $this->assertSame(1000 + 150, $totals->totalGross);
        $this->assertSame(490, $totals->discounts[0]['shipping_gross']);
        $this->assertSame([], $totals->discounts[0]['rates']);
        $this->assertSame($totals->totalGross, array_sum(array_map(static fn (VatBreakdownLine $row): int => $row->grossCents, $totals->vatBreakdown)));
    }

    public function testNoDiscountGivesNothingAndRefusesCoupons(): void
    {
        $totals = $this->calculator(new NoDiscount())->calculateLines([$this->line(1, 1000, 1, self::STANDARD)], couponCode: 'ANY');

        $this->assertSame(0, $totals->discountGross);
        $this->assertSame(lang('Cart.coupon.invalid'), $totals->couponError());
    }

    public function testEmptyCartCostsNothing(): void
    {
        $totals = $this->calculator()->calculateLines([], 'courier', 'cash_on_delivery');

        $this->assertTrue($totals->isEmpty());
        $this->assertSame(0, $totals->totalGross);
        $this->assertSame(0, $totals->shippingGross);
        $this->assertSame(0, $totals->paymentFeeGross);
        $this->assertSame([], $totals->vatBreakdown);
    }

    public function testCartOfOnlyUnavailableLinesCostsNothing(): void
    {
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 1000, 3, self::STANDARD, trackStock: true, stock: 0),
        ], 'courier');

        $this->assertFalse($totals->isEmpty());
        $this->assertTrue($totals->hasUnavailableLines());
        $this->assertSame(LineIssue::OutOfStock, $totals->unavailableLines[0]->issue);
        $this->assertSame(0, $totals->totalGross);
    }

    public function testLineAboveStockIsUnavailableUnlessBackorderIsAllowed(): void
    {
        $totals = $this->calculator()->calculateLines([
            $this->line(1, 1000, 3, self::STANDARD, trackStock: true, stock: 2),
            $this->line(2, 1000, 3, self::STANDARD, trackStock: true, stock: 2, backorder: true),
        ]);

        $this->assertSame(LineIssue::InsufficientStock, $totals->unavailableLines[0]->issue);
        $this->assertSame(2, $totals->unavailableLines[0]->maxQuantity);
        $this->assertSame([2], array_map(static fn ($line): int => $line->itemId, $totals->lines));
        $this->assertSame([1, 2], array_map(static fn ($line): int => $line->itemId, $totals->allLines()));
    }

    public function testVatPayerTotalsCarryTheMode(): void
    {
        $totals = $this->calculator()->calculateLines([$this->line(1, 1000, 1, self::STANDARD)]);

        $this->assertTrue($totals->vatPayer);
    }

    public function testNonVatPayerHasTheSameTotalsWithoutVat(): void
    {
        $inputs = [
            $this->line(1, 3000, 1, self::STANDARD),
            $this->line(2, 1000, 1, self::SUPER_REDUCED),
            $this->line(3, 1000, 1, self::STANDARD, purchasable: false),
        ];

        $payer    = $this->calculator()->calculateLines($inputs, 'courier', 'cash_on_delivery');
        $nonPayer = $this->calculator(vatPayer: false)->calculateLines($inputs, 'courier', 'cash_on_delivery');

        // Prices are final: nothing but the VAT changes.
        $this->assertFalse($nonPayer->vatPayer);
        $this->assertSame($payer->subtotalGross, $nonPayer->subtotalGross);
        $this->assertSame($payer->shippingGross, $nonPayer->shippingGross);
        $this->assertSame($payer->paymentFeeGross, $nonPayer->paymentFeeGross);
        $this->assertSame($payer->totalGross, $nonPayer->totalGross);
        $this->assertSame(4000 + 490 + 150, $nonPayer->totalGross);

        $this->assertGreaterThan(0, $payer->totalVat);
        $this->assertSame(0, $nonPayer->totalVat);
        $this->assertSame([], $nonPayer->vatBreakdown);
        $this->assertSame([], $nonPayer->vatBreakdownArray());

        foreach ([...$nonPayer->lines, ...$nonPayer->unavailableLines] as $line) {
            $this->assertNull($line->vatRate);
            $this->assertSame(0, $line->lineVat);
        }
    }

    public function testNonVatPayerDiscountReducesTheTotalOnly(): void
    {
        $discounts = new SpreadDiscount(1230);

        $totals = $this->calculator($discounts, vatPayer: false)->calculateLines([$this->line(1, 12300, 1, self::STANDARD)], couponCode: 'WELCOME');

        $this->assertSame(11070, $totals->totalGross);
        $this->assertSame(0, $totals->totalVat);
        $this->assertSame([], $totals->vatBreakdown);
    }

    public function testEmptyCartOfANonVatPayerCarriesTheMode(): void
    {
        $totals = $this->calculator(vatPayer: false)->calculateLines([]);

        $this->assertFalse($totals->vatPayer);
        $this->assertSame(0, $totals->totalVat);
    }

    public function testAllocateSplitsExactly(): void
    {
        $this->assertSame(['a' => 368, 'b' => 122], CartCalculator::allocate(490, ['a' => 3000, 'b' => 1000]));
        $this->assertSame(['a' => 34, 'b' => 33, 'c' => 33], CartCalculator::allocate(100, ['a' => 1, 'b' => 1, 'c' => 1]));
        $this->assertSame(['a' => 0, 'b' => 0], CartCalculator::allocate(0, ['a' => 5, 'b' => 5]));
    }

    public function testTotalsAreImmutable(): void
    {
        $this->assertTrue((new ReflectionClass(CartTotals::class))->isReadOnly());
        $this->assertTrue((new ReflectionClass(VatBreakdownLine::class))->isReadOnly());
    }

    private function calculator(?DiscountProviderInterface $discounts = new NoDiscount(), bool $vatPayer = true): CartCalculator
    {
        $tax = $this->createMock(TaxService::class);
        $tax->method('rateFor')->willReturnCallback(static fn (int $taxClassId): string => match ($taxClassId) {
            self::STANDARD      => '23.00',
            self::REDUCED       => '19.00',
            self::SUPER_REDUCED => '5.00',
            default             => throw new LogicException('Unknown tax class ' . $taxClassId),
        });

        $courier = new ShippingMethod([
            'code'            => 'courier',
            'driver'          => FlatRate::CODE,
            'price_gross'     => 490,
            'free_from_gross' => 6000,
            'is_active'       => 1,
        ]);
        $shippingMethods = $this->createMock(ShippingMethodModel::class);
        $shippingMethods->method('findActiveByCode')->willReturnCallback(static fn (string $code): ?ShippingMethod => $code === 'courier' ? $courier : null);

        $cod = new PaymentMethod([
            'code'      => 'cash_on_delivery',
            'driver'    => CashOnDelivery::CODE,
            'fee_gross' => 150,
            'is_active' => 1,
        ]);
        $paymentMethods = $this->createMock(PaymentMethodModel::class);
        $paymentMethods->method('findActiveByCode')->willReturnCallback(static fn (string $code): ?PaymentMethod => $code === 'cash_on_delivery' ? $cod : null);

        return new CartCalculator(
            new ShippingService($shippingMethods),
            new PaymentService($paymentMethods),
            $tax,
            $this->createStub(CartLineReader::class),
            $discounts,
            vatMode: new VatMode($vatPayer),
        );
    }

    private function line(
        int $itemId,
        int $unitPrice,
        int $quantity,
        int $taxClassId,
        int $weight = 0,
        bool $purchasable = true,
        bool $trackStock = false,
        int $stock = 0,
        bool $backorder = false,
    ): CartLineInput {
        return new CartLineInput(
            itemId: $itemId,
            variantId: $itemId * 10,
            productId: $itemId * 100,
            sku: 'SKU-' . $itemId,
            name: 'Product ' . $itemId,
            variantLabel: null,
            quantity: $quantity,
            unitPriceGross: $unitPrice,
            weightGrams: $weight,
            taxClassId: $taxClassId,
            purchasable: $purchasable,
            trackStock: $trackStock,
            allowBackorder: $backorder,
            stockOnHand: $stock,
        );
    }
}
