<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Services;

use DateTimeInterface;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\CartLineInput;
use IgniterShop\Cart\Data\CartTotals;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Cart\Data\VatBreakdownLine;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Libraries\CartLineReader;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Services\ShippingService;
use IgniterShop\Tax\Libraries\VatCalculator;
use IgniterShop\Tax\Services\TaxService;

/**
 * Computes a cart's totals in a fixed pipeline:
 *
 *  1. lines: unit price from the variant (or the accepted quote) times
 *     quantity; lines that cannot be bought are set aside and not counted
 *  2. subtotal
 *  3. shipping: the chosen method quoted by ShippingService for this cart
 *  4. payment fee of the chosen method, which must be combinable with the
 *     chosen shipping method (a refused combination counts as no payment
 *     method, so an order cannot be placed with it)
 *  5. discounts (DiscountProviderInterface): amounts taken off single
 *     lines, never more than a line costs, and off shipping (free
 *     shipping sets the shipping price to 0)
 *  6. VAT: per line from the line total at the rate in force now; shipping
 *     and fee are split over the line rates in proportion to their gross;
 *     a discount counts at the rates of the lines it was taken off; the VAT
 *     of each part is derived on its own, so rounding stays per part
 *  7. total
 *
 * A seller who is not a VAT payer (VatMode) charges no VAT: the prices are
 * final, so every total stays the same, while step 6 is skipped. Lines then
 * have no VAT rate (null) and zero VAT, totalVat is 0 and the breakdown is
 * empty, exactly like an order placed in that mode stores them.
 *
 * Integer cents only. Nothing is stored: the result is a CartTotals DTO.
 *
 * @internal
 */
final class CartCalculator
{
    private readonly ShippingService $shipping;
    private readonly PaymentService $payments;
    private readonly TaxService $tax;
    private readonly CartLineReader $reader;
    private readonly DiscountProviderInterface $discounts;
    private readonly VatMode $vatMode;

    /**
     * @var array<int, string> tax class id => rate, for one calculation
     */
    private array $rates = [];

    public function __construct(
        ?ShippingService $shipping = null,
        ?PaymentService $payments = null,
        ?TaxService $tax = null,
        ?CartLineReader $reader = null,
        ?DiscountProviderInterface $discounts = null,
        private readonly ?DateTimeInterface $now = null,
        ?VatMode $vatMode = null,
    ) {
        $this->shipping  = $shipping ?? new ShippingService();
        $this->payments  = $payments ?? new PaymentService();
        $this->tax       = $tax ?? new TaxService();
        $this->reader    = $reader ?? new CartLineReader();
        $this->discounts = $discounts ?? self::configuredDiscounts();
        $this->vatMode   = $vatMode ?? new VatMode();
    }

    public function calculate(Cart $cart, ?string $locale = null): CartTotals
    {
        $locale ??= service('language')->getLocale();

        return $this->calculateLines(
            $this->reader->read((int) $cart->id, $locale),
            $cart->shipping_method_code,
            $cart->payment_method_code,
            $cart->coupon_code,
            $cart->shippingCountry(),
            $cart->email,
            $cart->user_id,
        );
    }

    /**
     * The pipeline on already loaded lines.
     *
     * @param list<CartLineInput> $inputs
     */
    public function calculateLines(
        array $inputs,
        ?string $shippingCode = null,
        ?string $paymentCode = null,
        ?string $couponCode = null,
        ?string $countryCode = null,
        ?string $email = null,
        ?int $userId = null,
    ): CartTotals {
        $this->rates = [];
        $vatPayer    = $this->vatMode->isVatPayer();

        // 1. Lines
        $lines       = [];
        $unavailable = [];

        foreach ($inputs as $input) {
            $line = $this->line($input, $vatPayer);

            if ($line->isAvailable()) {
                $lines[] = $line;
            } else {
                $unavailable[] = $line;
            }
        }

        // 2. Subtotal
        $subtotal  = 0;
        $weight    = 0;
        $itemCount = 0;

        foreach ($lines as $line) {
            $subtotal += $line->lineTotalGross;
            $weight += $line->weightGrams * $line->quantity;
            $itemCount += $line->quantity;
        }

        $summary = new CartSummary($subtotal, $weight, $itemCount, $countryCode);

        // An empty cart costs nothing: no shipping, fee or discount.
        if ($lines === []) {
            return new CartTotals([], $unavailable, 0, 0, 0, 0, 0, 0, [], $summary, vatPayer: $vatPayer);
        }

        // 3. Shipping
        $quote         = $shippingCode !== null ? $this->shipping->quote($shippingCode, $summary) : null;
        $shippingGross = $quote instanceof ShippingQuote ? $quote->priceGross : 0;

        // 4. Payment fee, only for a method allowed with the shipping method
        $payment  = $paymentCode !== null ? $this->payments->find($paymentCode, $quote?->code) : null;
        $feeGross = $payment instanceof PaymentOption ? $payment->feeGross : 0;

        // 5. Discounts, off the goods and the shipping price only
        $result = self::capped(
            $this->discounts->apply(new DiscountContext($lines, $summary, $shippingGross, $quote?->code, $couponCode, $email, $userId)),
            $lines,
            $shippingGross,
        );

        $lineDiscounts    = [];
        $shippingDiscount = 0;

        foreach ($result->discounts as $discount) {
            foreach ($discount->lineAmounts as $itemId => $amount) {
                $lineDiscounts[$itemId] = ($lineDiscounts[$itemId] ?? 0) + $amount;
            }

            $shippingDiscount += $discount->shippingGross;
        }

        $lines         = array_map(static fn (CartLine $line): CartLine => $line->withDiscount($lineDiscounts[$line->itemId] ?? 0), $lines);
        $discountGross = array_sum($lineDiscounts);
        $shippingGross -= $shippingDiscount;
        $discounts = $this->discountSnapshot($result, $lines, $vatPayer);

        // 6. VAT, only for a VAT payer
        $breakdown = $vatPayer ? $this->vatBreakdown($lines, $shippingGross, $feeGross, $discounts) : [];
        $totalVat  = array_sum(array_map(static fn (VatBreakdownLine $line): int => $line->vatCents, $breakdown));

        // 7. Total
        $total = $subtotal + $shippingGross + $feeGross - $discountGross;

        return new CartTotals(
            lines: $lines,
            unavailableLines: $unavailable,
            subtotalGross: $subtotal,
            shippingGross: $shippingGross,
            paymentFeeGross: $feeGross,
            discountGross: $discountGross,
            totalGross: $total,
            totalVat: $totalVat,
            vatBreakdown: $breakdown,
            summary: $summary,
            shipping: $quote,
            payment: $payment,
            vatPayer: $vatPayer,
            discounts: $discounts,
            shippingDiscountGross: $shippingDiscount,
            discountResult: $result,
        );
    }

    /**
     * The discount provider in use, for recording usage at order placement.
     */
    public function discountProvider(): DiscountProviderInterface
    {
        return $this->discounts;
    }

    /**
     * Splits an amount over weights in proportion, in whole cents, so the
     * parts add up exactly to the amount (largest remainder; ties go to the
     * earlier key).
     *
     * @param array<int|string, int> $weights non-negative
     *
     * @return array<int|string, int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        $parts = array_fill_keys(array_keys($weights), 0);

        if ($amount === 0 || $total <= 0) {
            return $parts;
        }

        $remainders = [];
        $allocated  = 0;

        foreach ($weights as $key => $weight) {
            $share        = intdiv($amount * $weight, $total);
            $parts[$key]  = $share;
            $remainders[] = ['key' => $key, 'remainder' => ($amount * $weight) % $total];
            $allocated += $share;
        }

        usort($remainders, static fn (array $a, array $b): int => $b['remainder'] <=> $a['remainder']);

        for ($i = 0, $left = $amount - $allocated; $i < $left; $i++) {
            $parts[$remainders[$i]['key']]++;
        }

        return $parts;
    }

    private function line(CartLineInput $input, bool $vatPayer): CartLine
    {
        $issue = $input->issue();
        $total = $input->unitPriceGross * $input->quantity;
        $rate  = $issue === null && $vatPayer ? $this->rate($input->taxClassId) : null;

        return new CartLine(
            itemId: $input->itemId,
            variantId: $input->variantId,
            productId: $input->productId,
            sku: $input->sku,
            name: $input->name,
            variantLabel: $input->variantLabel,
            quantity: $input->quantity,
            unitPriceGross: $input->unitPriceGross,
            lineTotalGross: $total,
            vatRate: $rate,
            lineVat: $rate !== null ? VatCalculator::vatFromGross($total, $rate) : 0,
            weightGrams: $input->weightGrams,
            maxQuantity: $input->maxQuantity(),
            issue: $issue,
            inquiryId: $input->inquiryId,
            basePriceGross: $input->basePriceGross,
            nextTier: $input->nextTier,
            madeToOrder: $input->madeToOrder,
            leadTimeDays: $input->leadTimeDays,
            personalization: $input->personalization,
        );
    }

    /**
     * The provider's discounts limited to what the cart costs: applied in
     * order, each takes at most what is left of a line or of the shipping
     * price; amounts for lines not in the cart are dropped.
     *
     * @param list<CartLine> $lines
     */
    private static function capped(DiscountResult $result, array $lines, int $shippingGross): DiscountResult
    {
        $left = [];

        foreach ($lines as $line) {
            $left[$line->itemId] = $line->lineTotalGross;
        }

        $discounts = [];

        foreach ($result->discounts as $discount) {
            $amounts = [];

            foreach ($discount->lineAmounts as $itemId => $amount) {
                $amount = max(0, min($amount, $left[$itemId] ?? 0));

                if ($amount > 0) {
                    $amounts[$itemId] = $amount;
                    $left[$itemId] -= $amount;
                }
            }

            $shipping = max(0, min($discount->shippingGross, $shippingGross));
            $shippingGross -= $shipping;

            $discounts[] = new AppliedDiscount($discount->id, $discount->name, $discount->code, $discount->type, $amounts, $shipping);
        }

        return new DiscountResult($discounts, $result->couponError);
    }

    /**
     * The applied discounts as stored on an order. For a VAT payer the
     * goods part is split by the rates of the lines it was taken off,
     * with the VAT of each part derived on its own.
     *
     * @param list<CartLine> $lines
     *
     * @return list<array{id: int|null, name: string, code: string|null, type: string, gross: int, shipping_gross: int, rates: list<array{rate: string, gross: int, vat: int}>}>
     */
    private function discountSnapshot(DiscountResult $result, array $lines, bool $vatPayer): array
    {
        $rates = [];

        foreach ($lines as $line) {
            $rates[$line->itemId] = (string) $line->vatRate;
        }

        $snapshot = [];

        foreach ($result->discounts as $discount) {
            $byRate = [];

            if ($vatPayer) {
                foreach ($discount->lineAmounts as $itemId => $amount) {
                    $byRate[$rates[$itemId]] = ($byRate[$rates[$itemId]] ?? 0) + $amount;
                }

                uksort($byRate, static fn (int|string $a, int|string $b): int => VatCalculator::toBasisPoints($b) <=> VatCalculator::toBasisPoints($a));
            }

            $parts = [];

            foreach ($byRate as $rate => $amount) {
                $parts[] = ['rate' => $rate, 'gross' => $amount, 'vat' => VatCalculator::vatFromGross($amount, $rate)];
            }

            $snapshot[] = [
                'id'             => $discount->id,
                'name'           => $discount->name,
                'code'           => $discount->code,
                'type'           => $discount->type,
                'gross'          => $discount->goodsGross(),
                'shipping_gross' => $discount->shippingGross,
                'rates'          => $parts,
            ];
        }

        return $snapshot;
    }

    /**
     * @param list<CartLine>                                                                                                                                                    $lines     available lines, each with a rate
     * @param list<array{id: int|null, name: string, code: string|null, type: string, gross: int, shipping_gross: int, rates: list<array{rate: string, gross: int, vat: int}>}> $discounts
     *
     * @return list<VatBreakdownLine>
     */
    private function vatBreakdown(array $lines, int $shippingGross, int $feeGross, array $discounts): array
    {
        $gross = [];
        $vat   = [];

        foreach ($lines as $line) {
            $rate         = (string) $line->vatRate;
            $gross[$rate] = ($gross[$rate] ?? 0) + $line->lineTotalGross;
            $vat[$rate]   = ($vat[$rate] ?? 0) + $line->lineVat;
        }

        // Highest rate first, so it also receives a rounding cent first.
        uksort($gross, static fn (int|string $a, int|string $b): int => VatCalculator::toBasisPoints($b) <=> VatCalculator::toBasisPoints($a));

        $weights = $gross;

        foreach ([$shippingGross, $feeGross] as $amount) {
            foreach (self::allocate($amount, $weights) as $rate => $part) {
                $rate = (string) $rate;
                $gross[$rate] += $part;
                $vat[$rate] += VatCalculator::vatFromGross($part, $rate);
            }
        }

        foreach ($discounts as $discount) {
            foreach ($discount['rates'] as $part) {
                $gross[$part['rate']] -= $part['gross'];
                $vat[$part['rate']] -= $part['vat'];
            }
        }

        $breakdown = [];

        foreach ($gross as $rate => $amount) {
            $breakdown[] = new VatBreakdownLine($rate, $amount, $vat[$rate]);
        }

        return $breakdown;
    }

    /**
     * The rate in force as "23.00", always with two decimals, so it is a
     * string key in the breakdown and one rate never appears twice.
     */
    private function rate(int $taxClassId): string
    {
        if (! isset($this->rates[$taxClassId])) {
            $basisPoints = VatCalculator::toBasisPoints($this->tax->rateFor($taxClassId, $this->now));

            $this->rates[$taxClassId] = sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
        }

        return $this->rates[$taxClassId];
    }

    private static function configuredDiscounts(): DiscountProviderInterface
    {
        $class = config(CartConfig::class)->discountProvider;

        return new $class();
    }
}
