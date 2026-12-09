<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Orders\Entities\Order;

/**
 * The admin form that edits an order's contact details and addresses:
 * its fields, the current values of an order and the validation rules.
 *
 * The rules are the checkout's (IgniterShop\Checkout\Libraries\CheckoutForm),
 * with the Customers rule set for business ids, country and postal code.
 * Field names are flat so valid_zip[billing_country_code] sees the other
 * field. The shipping fields exist only when the order has a shipping
 * address (not for a pickup point without one).
 *
 * @internal
 */
final class OrderContactForm
{
    public const array FIELDS = [
        'email', 'phone',
        'billing_name', 'billing_company', 'billing_street', 'billing_city', 'billing_zip', 'billing_country_code',
        'company_id', 'tax_id', 'vat_id',
        'shipping_name', 'shipping_company', 'shipping_street', 'shipping_city', 'shipping_zip', 'shipping_country_code', 'shipping_phone',
    ];
    private const string PHONE_RULE = 'regex_match[/^\+?[0-9 ()\/-]{6,32}$/]';

    /**
     * The form's values for the order as it is.
     *
     * @return array<string, string>
     */
    public static function values(Order $order): array
    {
        $billing  = $order->billing_address;
        $shipping = $order->shipping_address ?? [];
        $values   = [
            'email' => $order->email,
            'phone' => (string) $order->phone,
        ];

        foreach (['name', 'company', 'street', 'city', 'zip', 'country_code'] as $field) {
            $values['billing_' . $field]  = (string) ($billing[$field] ?? '');
            $values['shipping_' . $field] = (string) ($shipping[$field] ?? '');
        }

        foreach (['company_id', 'tax_id', 'vat_id'] as $field) {
            $values[$field] = (string) ($billing[$field] ?? '');
        }

        $values['shipping_phone'] = (string) ($shipping['phone'] ?? '');

        return $values;
    }

    /**
     * The submitted values, trimmed, with country codes and the VAT id in
     * upper case and the e-mail in lower case. Missing fields are empty.
     *
     * @param array<string, mixed> $post
     *
     * @return array<string, string>
     */
    public static function normalise(array $post): array
    {
        $input = [];

        foreach (self::FIELDS as $field) {
            $value         = $post[$field] ?? '';
            $input[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        foreach (['billing_country_code', 'shipping_country_code', 'vat_id'] as $field) {
            $input[$field] = strtoupper($input[$field]);
        }

        $input['email'] = mb_strtolower($input['email']);

        return $input;
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    public static function rules(bool $withShipping): array
    {
        $rules = [
            'email'                => ['label' => 'Orders.fields.email', 'rules' => 'required|max_length[254]|valid_email'],
            'phone'                => ['label' => 'Orders.fields.phone', 'rules' => 'required|' . self::PHONE_RULE],
            'billing_name'         => ['label' => 'Orders.fields.name', 'rules' => 'required|max_length[191]'],
            'billing_company'      => ['label' => 'Orders.fields.company', 'rules' => 'permit_empty|max_length[255]'],
            'billing_street'       => ['label' => 'Orders.fields.street', 'rules' => 'required|max_length[191]'],
            'billing_city'         => ['label' => 'Orders.fields.city', 'rules' => 'required|max_length[191]'],
            'billing_zip'          => ['label' => 'Orders.fields.zip', 'rules' => 'required|valid_zip[billing_country_code]'],
            'billing_country_code' => ['label' => 'Orders.fields.country_code', 'rules' => 'required|valid_country_code'],
            'company_id'           => ['label' => 'Orders.fields.company_id', 'rules' => 'permit_empty|valid_company_id[billing_country_code]'],
            'tax_id'               => ['label' => 'Orders.fields.tax_id', 'rules' => 'permit_empty|valid_tax_id[billing_country_code]'],
            'vat_id'               => ['label' => 'Orders.fields.vat_id', 'rules' => 'permit_empty|valid_vat_id[billing_country_code]'],
        ];

        if ($withShipping) {
            $rules += [
                'shipping_name'         => ['label' => 'Orders.fields.name', 'rules' => 'required|max_length[191]'],
                'shipping_company'      => ['label' => 'Orders.fields.company', 'rules' => 'permit_empty|max_length[191]'],
                'shipping_street'       => ['label' => 'Orders.fields.street', 'rules' => 'required|max_length[191]'],
                'shipping_city'         => ['label' => 'Orders.fields.city', 'rules' => 'required|max_length[191]'],
                'shipping_zip'          => ['label' => 'Orders.fields.zip', 'rules' => 'required|valid_zip[shipping_country_code]'],
                'shipping_country_code' => ['label' => 'Orders.fields.country_code', 'rules' => 'required|valid_country_code'],
                'shipping_phone'        => ['label' => 'Orders.fields.phone', 'rules' => 'permit_empty|' . self::PHONE_RULE],
            ];
        }

        return $rules;
    }
}
