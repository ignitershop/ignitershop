<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Enums\InvoiceType;
use IgniterShop\Invoices\Exceptions\InvoiceException;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Payments\Libraries\PaymentReference;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Tax\Libraries\VatCalculator;

/**
 * Builds the `data` snapshot of a document: everything the PDF and the
 * e-invoice XML show, copied at issue time, so later changes to the order
 * or the seller settings never alter an issued document. It carries every
 * EN 16931 core field the shop can fill.
 *
 * Amounts are integer cents. Prices are gross, so each line keeps
 * gross, VAT (VatCalculator, rounded per line as on the order) and
 * net = gross - VAT; the VAT breakdown sums the lines per rate, which
 * reproduces the order's breakdown exactly. Shipping and the payment fee
 * follow the goods: they are split across the rates in proportion to the
 * goods (CartCalculator::allocate), one line per rate. Each discount is a
 * negative line per rate with the amounts the order stored for it
 * (orders.discounts); an order without that snapshot falls back to
 * splitting its discount_gross like shipping.
 *
 * When the seller is not a VAT payer (no VAT ID in the settings), the
 * document shows no VAT at all: lines have no rate, net equals gross and
 * the breakdown is empty.
 *
 * Credit notes negate the quantities and amounts of the invoice they
 * reverse; unit prices stay positive.
 *
 * @internal
 */
final readonly class InvoiceSnapshot
{
    public const int VERSION = 1;

    /**
     * UN/ECE rec. 20 "one" (piece).
     */
    public const string UNIT_CODE = 'C62';

    /**
     * UNCL 4461 payment means codes.
     */
    public const string MEANS_CASH = '10';

    public const string MEANS_CREDIT_TRANSFER = '58';
    public const string MEANS_OTHER           = 'ZZZ';

    private SellerSettings $seller;
    private InvoicesConfig $config;

    public function __construct(?SellerSettings $seller = null, ?InvoicesConfig $config = null)
    {
        $this->seller = $seller ?? new SellerSettings();
        $this->config = $config ?? config(InvoicesConfig::class);
    }

    /**
     * The snapshot of an order's invoice.
     *
     * @param list<OrderItem> $items
     *
     * @return array<string, mixed>
     *
     * @throws InvoiceException when the lines do not add up to the order totals
     */
    public function forOrder(Order $order, array $items, ?Payment $payment, string $number, Time $issuedAt, bool $paid): array
    {
        $locale = $order->locale;
        $seller = $this->seller();
        // A VAT payer now, and when the order was placed: an order placed
        // without VAT has no VAT to invoice.
        $vatPayer  = VatMode::isVatId($seller['vat_id']) && $order->sellerIsVatPayer();
        $issueDate = $issuedAt->format('Y-m-d');
        $lines     = $vatPayer ? $this->vatLines($order, $items) : $this->plainLines($order, $items);
        $breakdown = $vatPayer ? self::breakdown($lines) : [];
        $net       = array_sum(array_column($lines, 'net'));
        $vat       = array_sum(array_column($lines, 'vat'));
        $gross     = $net + $vat;

        if ($gross !== $order->total_gross || ($vatPayer && $vat !== $order->total_vat)) {
            throw InvoiceException::forTotals($order->number);
        }

        $prepaid = $paid ? $gross : 0;

        return [
            'version'           => self::VERSION,
            'type'              => InvoiceType::Invoice->value,
            'type_code'         => InvoiceType::Invoice->typeCode(),
            'number'            => $number,
            'currency'          => $order->currency,
            'locale'            => $locale,
            'issue_date'        => $issueDate,
            'tax_point_date'    => $issueDate,
            'due_date'          => $paid ? $issueDate : $issuedAt->addDays($this->config->dueDays)->format('Y-m-d'),
            'seller_vat_payer'  => $vatPayer,
            'seller'            => $seller,
            'buyer'             => self::buyer($order),
            'order'             => ['number' => $order->number, 'placed_at' => $order->placed_at->format('Y-m-d')],
            'payment'           => $this->payment($order, $payment, $seller, $paid),
            'lines'             => $lines,
            'vat_breakdown'     => $breakdown,
            'totals'            => ['net' => $net, 'vat' => $vat, 'gross' => $gross, 'prepaid' => $prepaid, 'payable' => $gross - $prepaid],
            'preceding_invoice' => null,
            'reason'            => null,
        ];
    }

    /**
     * The snapshot of a credit note reversing the invoice in full: the
     * invoice's parties and lines with negated quantities and amounts.
     *
     * @return array<string, mixed>
     */
    public function creditNote(Invoice $invoice, string $number, Time $issuedAt, ?string $reason): array
    {
        $data      = $invoice->data;
        $issueDate = $issuedAt->format('Y-m-d');

        /** @var list<array<string, mixed>> $lines */
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];

        /** @var list<array<string, mixed>> $breakdown */
        $breakdown = is_array($data['vat_breakdown'] ?? null) ? $data['vat_breakdown'] : [];

        /** @var array<string, int> $totals */
        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];

        $payment = is_array($data['payment'] ?? null) ? $data['payment'] : [];
        $gross   = -(int) ($totals['gross'] ?? 0);

        return [
            ...$data,
            'type'           => InvoiceType::CreditNote->value,
            'type_code'      => InvoiceType::CreditNote->typeCode(),
            'number'         => $number,
            'issue_date'     => $issueDate,
            'tax_point_date' => $issueDate,
            'due_date'       => $issueDate,
            'payment'        => [...$payment, 'paid' => false],
            'lines'          => array_map(static fn (array $line): array => [
                ...$line,
                'quantity' => -(int) $line['quantity'],
                'net'      => -(int) $line['net'],
                'vat'      => -(int) $line['vat'],
                'gross'    => -(int) $line['gross'],
            ], $lines),
            'vat_breakdown' => array_map(static fn (array $row): array => [
                ...$row,
                'taxable' => -(int) $row['taxable'],
                'vat'     => -(int) $row['vat'],
                'gross'   => -(int) $row['gross'],
            ], $breakdown),
            'totals' => [
                'net'     => -(int) ($totals['net'] ?? 0),
                'vat'     => -(int) ($totals['vat'] ?? 0),
                'gross'   => $gross,
                'prepaid' => 0,
                'payable' => $gross,
            ],
            'preceding_invoice' => ['number' => $invoice->number, 'issue_date' => (string) ($data['issue_date'] ?? $invoice->issued_at->format('Y-m-d'))],
            'reason'            => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null,
        ];
    }

    /**
     * The seller from the settings, as they are now.
     *
     * @return array<string, string>
     */
    private function seller(): array
    {
        $settings = $this->seller->all();
        $value    = static fn (string $key): string => trim((string) ($settings[$key] ?? ''));

        return [
            'name'           => $value('companyName'),
            'street'         => $value('street'),
            'city'           => $value('city'),
            'zip'            => $value('zip'),
            'country_code'   => strtoupper($value('countryCode')),
            'company_id'     => $value('companyId'),
            'tax_id'         => $value('taxId'),
            'vat_id'         => $value('vatId'),
            'email'          => $value('email'),
            'phone'          => $value('phone'),
            'iban'           => $value('iban'),
            'bic'            => $value('bic'),
            'footer'         => $value('invoiceFooter'),
            'trade_register' => $value('tradeRegisterText'),
        ];
    }

    /**
     * The buyer from the order's billing address snapshot.
     *
     * @return array<string, string>
     */
    private static function buyer(Order $order): array
    {
        $address = $order->billing_address;
        $value   = static fn (string $key): string => is_scalar($address[$key] ?? null) ? trim((string) $address[$key]) : '';

        return [
            'name'         => $value('name'),
            'company'      => $value('company'),
            'street'       => $value('street'),
            'city'         => $value('city'),
            'zip'          => $value('zip'),
            'country_code' => strtoupper($value('country_code')),
            'company_id'   => $value('company_id'),
            'tax_id'       => $value('tax_id'),
            'vat_id'       => $value('vat_id'),
            'email'        => $order->email,
            'phone'        => $value('phone') !== '' ? $value('phone') : (string) $order->phone,
        ];
    }

    /**
     * How the order is paid: the account the customer was told to pay to
     * (kept on the payment), with the payment reference.
     *
     * @param array<string, string> $seller
     *
     * @return array<string, mixed>
     */
    private function payment(Order $order, ?Payment $payment, array $seller, bool $paid): array
    {
        $details = $payment?->instructions()['details'] ?? [];
        $iban    = (string) ($details['iban'] ?? $seller['iban']);
        $bic     = (string) ($details['bic'] ?? ($iban === $seller['iban'] ? $seller['bic'] : ''));

        $means = match (true) {
            in_array($order->payment_method_code, $this->config->issueOnShipment, true) => self::MEANS_CASH,
            $iban !== ''                                                                => self::MEANS_CREDIT_TRANSFER,
            default                                                                     => self::MEANS_OTHER,
        };

        return [
            'method_code' => $order->payment_method_code,
            'method_name' => $order->payment_method_name,
            'means_code'  => $means,
            'reference'   => (string) ($details['reference'] ?? PaymentReference::for($order->number)),
            'iban'        => $means === self::MEANS_CREDIT_TRANSFER ? $iban : '',
            'bic'         => $means === self::MEANS_CREDIT_TRANSFER ? $bic : '',
            'paid'        => $paid,
        ];
    }

    /**
     * Lines with VAT: the order items as they are, then shipping, the
     * payment fee and the discount split across the goods' rates.
     *
     * @param list<OrderItem> $items
     *
     * @return list<array<string, mixed>>
     */
    private function vatLines(Order $order, array $items): array
    {
        $lines   = [];
        $weights = [];

        foreach ($items as $item) {
            $rate           = self::rate((string) $item->vat_rate);
            $weights[$rate] = ($weights[$rate] ?? 0) + $item->line_total_gross;
            $lines[]        = self::line('item', $item->name, $item->sku, $item->variant_label, $item->quantity, $item->unit_price_gross, $rate, $item->line_total_gross, $item->line_vat, $item->personalization);
        }

        // Highest rate first, as CartCalculator does, so the rounding cents
        // land where they landed on the order.
        uksort($weights, static fn (int|string $a, int|string $b): int => VatCalculator::toBasisPoints($b) <=> VatCalculator::toBasisPoints($a));

        foreach ($this->extras($order) as [$kind, $name, $amount, $sign]) {
            if ($kind === 'discount' && self::orderDiscounts($order) !== []) {
                continue;
            }

            foreach (CartCalculator::allocate($amount, $weights) as $rate => $part) {
                if ($part === 0) {
                    continue;
                }

                $rate    = (string) $rate;
                $lines[] = self::line($kind, $name, null, null, $sign, $part, $rate, $sign * $part, $sign * VatCalculator::vatFromGross($part, $rate));
            }
        }

        foreach (self::orderDiscounts($order) as $discount) {
            foreach ($discount['rates'] as $part) {
                $rate    = self::rate($part['rate']);
                $lines[] = self::line('discount', $this->discountName($order, $discount), null, null, -1, $part['gross'], $rate, -$part['gross'], -$part['vat']);
            }
        }

        return self::numbered($lines);
    }

    /**
     * The discounts the order stored, with a goods part; a free-shipping
     * discount already left the shipping price at 0.
     *
     * @return list<array{name: string, code: string|null, gross: int, rates: list<array{rate: string, gross: int, vat: int}>}>
     */
    private static function orderDiscounts(Order $order): array
    {
        $discounts = [];

        foreach ($order->discounts ?? [] as $discount) {
            if (! is_array($discount) || (int) ($discount['gross'] ?? 0) <= 0) {
                continue;
            }

            $rates = [];

            foreach (is_array($discount['rates'] ?? null) ? $discount['rates'] : [] as $part) {
                if (is_array($part) && (int) ($part['gross'] ?? 0) > 0) {
                    $rates[] = ['rate' => (string) $part['rate'], 'gross' => (int) $part['gross'], 'vat' => (int) ($part['vat'] ?? 0)];
                }
            }

            $discounts[] = [
                'name'  => (string) ($discount['name'] ?? ''),
                'code'  => isset($discount['code']) && is_string($discount['code']) ? $discount['code'] : null,
                'gross' => (int) $discount['gross'],
                'rates' => $rates,
            ];
        }

        return $discounts;
    }

    /**
     * @param array{name: string, code: string|null, gross: int, rates: list<array{rate: string, gross: int, vat: int}>} $discount
     */
    private function discountName(Order $order, array $discount): string
    {
        $name = $discount['name'] !== '' ? $discount['name'] : lang('Invoices.lines.discount', [(string) $discount['code']], $order->locale);

        return $discount['code'] !== null && ! str_contains($name, $discount['code']) ? $name . ' (' . $discount['code'] . ')' : $name;
    }

    /**
     * Lines without VAT, for a seller who is not a VAT payer.
     *
     * @param list<OrderItem> $items
     *
     * @return list<array<string, mixed>>
     */
    private function plainLines(Order $order, array $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = self::line('item', $item->name, $item->sku, $item->variant_label, $item->quantity, $item->unit_price_gross, null, $item->line_total_gross, 0, $item->personalization);
        }

        foreach ($this->extras($order) as [$kind, $name, $amount, $sign]) {
            if ($kind === 'discount' && self::orderDiscounts($order) !== []) {
                continue;
            }

            $lines[] = self::line($kind, $name, null, null, $sign, $amount, null, $sign * $amount, 0);
        }

        foreach (self::orderDiscounts($order) as $discount) {
            $lines[] = self::line('discount', $this->discountName($order, $discount), null, null, -1, $discount['gross'], null, -$discount['gross'], 0);
        }

        return self::numbered($lines);
    }

    /**
     * Shipping, payment fee and discount of the order, when not zero.
     *
     * @return list<array{string, string, int, int}> kind, name, gross amount, sign (quantity)
     */
    private function extras(Order $order): array
    {
        $locale = $order->locale;
        $extras = [];

        if ($order->shipping_gross > 0) {
            $extras[] = ['shipping', lang('Invoices.lines.shipping', [$order->shipping_method_name], $locale), $order->shipping_gross, 1];
        }

        if ($order->payment_fee_gross > 0) {
            $extras[] = ['payment_fee', lang('Invoices.lines.paymentFee', [$order->payment_method_name], $locale), $order->payment_fee_gross, 1];
        }

        if ($order->discount_gross > 0) {
            $extras[] = ['discount', lang('Invoices.lines.discount', [(string) $order->coupon_code], $locale), $order->discount_gross, -1];
        }

        return $extras;
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(string $kind, string $name, ?string $sku, ?string $variantLabel, int $quantity, int $unitPriceGross, ?string $rate, int $gross, int $vat, ?string $personalization = null): array
    {
        $net = $gross - $vat;

        return [
            'kind'             => $kind,
            'name'             => $name,
            'sku'              => $sku,
            'variant_label'    => $variantLabel,
            'personalization'  => $personalization,
            'quantity'         => $quantity,
            'unit_code'        => self::UNIT_CODE,
            'unit_price_gross' => $unitPriceGross,
            // Display only: the exact unit net price is net / quantity.
            'unit_price_net' => $quantity === 0 ? 0 : intdiv(2 * abs($net) + abs($quantity), 2 * abs($quantity)),
            'vat_rate'       => $rate,
            'vat_category'   => $rate === null ? null : self::category($rate),
            'net'            => $net,
            'vat'            => $vat,
            'gross'          => $gross,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return list<array<string, mixed>>
     */
    private static function numbered(array $lines): array
    {
        foreach ($lines as $index => $line) {
            $lines[$index] = ['id' => $index + 1, ...$line];
        }

        return $lines;
    }

    /**
     * Net, VAT and gross per rate, highest rate first.
     *
     * @param list<array<string, mixed>> $lines
     *
     * @return list<array{rate: string, category: string, taxable: int, vat: int, gross: int}>
     */
    private static function breakdown(array $lines): array
    {
        $rows = [];

        foreach ($lines as $line) {
            $rate = (string) $line['vat_rate'];
            $rows[$rate] ??= ['rate' => $rate, 'category' => self::category($rate), 'taxable' => 0, 'vat' => 0, 'gross' => 0];
            $rows[$rate]['taxable'] += (int) $line['net'];
            $rows[$rate]['vat'] += (int) $line['vat'];
            $rows[$rate]['gross'] += (int) $line['gross'];
        }

        uksort($rows, static fn (int|string $a, int|string $b): int => VatCalculator::toBasisPoints($b) <=> VatCalculator::toBasisPoints($a));

        return array_values($rows);
    }

    /**
     * "23" or "23.0" => "23.00".
     */
    private static function rate(string $rate): string
    {
        $basisPoints = VatCalculator::toBasisPoints($rate);

        return sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
    }

    /**
     * UNCL 5305 VAT category: S (standard and reduced rates), Z (zero).
     */
    private static function category(string $rate): string
    {
        return VatCalculator::toBasisPoints($rate) === 0 ? 'Z' : 'S';
    }
}
