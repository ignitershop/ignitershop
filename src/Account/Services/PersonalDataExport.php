<?php

declare(strict_types=1);

namespace IgniterShop\Account\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Models\OrderItemModel;

/**
 * GDPR data export (right of access, art. 15 and 20): everything the shop
 * keeps about a customer and their account, as one JSON document. The
 * customer downloads it from their account; staff download it for any
 * customer (with or without an account) from the admin.
 *
 * It is built on request and sent straight to the browser; it is never
 * written to disk. Internal ids are left out; orders appear by number and
 * public id.
 *
 * @internal
 */
final readonly class PersonalDataExport
{
    public const int VERSION = 1;

    private AccountService $account;

    public function __construct(?AccountService $account = null)
    {
        $this->account = $account ?? new AccountService();
    }

    /**
     * @return array<string, mixed>
     */
    public function build(?User $user, Customer $customer): array
    {
        $orders = $this->account->allOrders($customer, $user);

        return [
            'format'       => 'personal-data-export',
            'version'      => self::VERSION,
            'generated_at' => Time::now()->format(DATE_ATOM),
            'account'      => $user instanceof User ? [
                'email'       => $user->getEmail(),
                'username'    => $user->username,
                'created_at'  => $this->date($user->created_at),
                'last_active' => $this->date($user->last_active),
            ] : null,
            'customer' => [
                'email'        => $customer->email,
                'first_name'   => $customer->first_name,
                'last_name'    => $customer->last_name,
                'phone'        => $customer->phone,
                'company_name' => $customer->company_name,
                'company_id'   => $customer->company_id,
                'tax_id'       => $customer->tax_id,
                'vat_id'       => $customer->vat_id,
                'created_at'   => $this->date($customer->created_at),
                'updated_at'   => $this->date($customer->updated_at),
            ],
            'addresses' => array_map($this->address(...), model(CustomerAddressModel::class, false)->forCustomer((int) $customer->id)),
            'consents'  => [
                'marketing' => [
                    'granted'    => $customer->hasMarketingConsent(),
                    'granted_at' => $this->date($customer->marketing_consent_at),
                ],
                'terms' => array_map(fn (Order $order): array => [
                    'order_number' => $order->number,
                    'version'      => $order->terms_version,
                    'accepted_at'  => $this->date($order->terms_accepted_at),
                ], $orders),
            ],
            'orders' => array_map($this->order(...), $orders),
        ];
    }

    /**
     * The export staff download for a customer from the admin: build(),
     * then fires `customer.exported` (customer id) for the audit log. The
     * customer's own download uses build() and fires nothing.
     *
     * @return array<string, mixed>
     */
    public function buildForStaff(?User $user, Customer $customer): array
    {
        $export = $this->build($user, $customer);

        Events::trigger('customer.exported', (int) $customer->id);

        return $export;
    }

    /**
     * The download's file name from the shop name, e.g.
     * `my-shop-data-2026-11-19.json`.
     */
    public function fileName(): string
    {
        helper('text');
        $slug = url_title(convert_accented_characters((string) setting('Shop.name')), '-', true);

        return ($slug === '' ? 'personal' : $slug) . '-data-' . Time::now()->format('Y-m-d') . '.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function address(CustomerAddress $address): array
    {
        return [
            'type'         => $address->type,
            'name'         => $address->name,
            'company'      => $address->company,
            'street'       => $address->street,
            'city'         => $address->city,
            'zip'          => $address->zip,
            'country_code' => $address->country_code,
            'phone'        => $address->phone,
            'is_default'   => $address->is_default,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function order(Order $order): array
    {
        return [
            'number'            => $order->number,
            'public_id'         => $order->public_id,
            'placed_at'         => $this->date($order->placed_at),
            'status'            => $order->status,
            'payment_status'    => $order->payment_status,
            'email'             => $order->email,
            'phone'             => $order->phone,
            'billing_address'   => $order->billing_address,
            'shipping_address'  => $order->shipping_address,
            'shipping_method'   => $order->shipping_method_name,
            'payment_method'    => $order->payment_method_name,
            'note'              => $order->note,
            'total_gross_cents' => $order->total_gross,
            'total_vat_cents'   => $order->total_vat,
            'ip_address'        => $order->ip_address,
            'items'             => array_map(static fn (OrderItem $item): array => [
                'sku'                    => $item->sku,
                'name'                   => $item->name,
                'variant'                => $item->variant_label,
                'quantity'               => $item->quantity,
                'unit_price_gross_cents' => $item->unit_price_gross,
                'line_total_gross_cents' => $item->line_total_gross,
            ], model(OrderItemModel::class, false)->forOrder($order->id)),
        ];
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof Time) {
            return $value->format(DATE_ATOM);
        }

        return is_string($value) && $value !== '' ? Time::parse($value)->format(DATE_ATOM) : null;
    }
}
