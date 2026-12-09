<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Libraries;

use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Libraries\BusinessIdFormats;
use IgniterShop\Customers\Validation\CustomerRules;
use IgniterShop\Orders\Data\CheckoutData;

/**
 * The checkout form: its fields, the validation rules (with the Customers
 * rules for business ids, country and postal code) and the conversion of
 * the validated input to CheckoutData.
 *
 * Field names are flat (billing_street, shipping_zip, …) so rules such as
 * valid_zip[billing_country_code] can see the other field.
 *
 * @internal
 */
final class CheckoutForm
{
    public const array FIELDS = [
        'email', 'phone', 'first_name', 'last_name',
        'billing_street', 'billing_city', 'billing_zip', 'billing_country_code',
        'is_company', 'company_name', 'company_id', 'tax_id', 'vat_id',
        'ship_to_billing',
        'shipping_name', 'shipping_company', 'shipping_street', 'shipping_city', 'shipping_zip', 'shipping_country_code', 'shipping_phone',
        'shipping_method_code', 'payment_method_code',
        'note', 'terms', 'marketing_consent',
    ];

    /**
     * The phone numbers the form takes: digits, spaces, +, brackets, / and -.
     */
    public const string PHONE_PATTERN = '^\\+?[0-9 \\(\\)\\/\\-]{6,32}$';

    /**
     * Field => key of its messages under Checkout.messages.
     */
    private const array MESSAGE_KEYS = [
        'email'                 => 'email',
        'phone'                 => 'phone',
        'first_name'            => 'first_name',
        'last_name'             => 'last_name',
        'billing_street'        => 'street',
        'billing_city'          => 'city',
        'billing_zip'           => 'zip',
        'billing_country_code'  => 'country',
        'company_name'          => 'company_name',
        'company_id'            => 'company_id',
        'tax_id'                => 'tax_id',
        'vat_id'                => 'vat_id',
        'shipping_name'         => 'shipping_name',
        'shipping_company'      => 'company_name',
        'shipping_street'       => 'street',
        'shipping_city'         => 'city',
        'shipping_zip'          => 'zip',
        'shipping_country_code' => 'country',
        'shipping_phone'        => 'phone',
        'shipping_method_code'  => 'shipping_method',
        'payment_method_code'   => 'payment_method',
        'note'                  => 'note',
    ];

    private const string PHONE_RULE = 'regex_match[/^\+?[0-9 ()\/-]{6,32}$/]';

    /**
     * The submitted values, trimmed, with country codes in upper case.
     * Fields that were not sent are empty strings.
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
     * @param array<string, string> $input normalised input
     *
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    public static function rules(array $input): array
    {
        $company  = $input['is_company'] === '1';
        $shipping = $input['ship_to_billing'] !== '1';

        $rules = [
            'email'                => ['label' => 'Checkout.fields.email', 'rules' => 'required|max_length[254]|valid_email'],
            'phone'                => ['label' => 'Checkout.fields.phone', 'rules' => 'required|' . self::PHONE_RULE],
            'first_name'           => ['label' => 'Checkout.fields.first_name', 'rules' => 'required|max_length[100]'],
            'last_name'            => ['label' => 'Checkout.fields.last_name', 'rules' => 'required|max_length[100]'],
            'billing_street'       => ['label' => 'Checkout.fields.street', 'rules' => 'required|max_length[191]'],
            'billing_city'         => ['label' => 'Checkout.fields.city', 'rules' => 'required|max_length[191]'],
            'billing_zip'          => ['label' => 'Checkout.fields.zip', 'rules' => 'required|valid_zip[billing_country_code]'],
            'billing_country_code' => ['label' => 'Checkout.fields.country_code', 'rules' => 'required|valid_country_code'],
            'is_company'           => ['label' => 'Checkout.fields.is_company', 'rules' => 'permit_empty|in_list[1]'],
            'company_name'         => ['label' => 'Checkout.fields.company_name', 'rules' => ($company ? 'required' : 'permit_empty') . '|max_length[255]'],
            'company_id'           => ['label' => 'Checkout.fields.company_id', 'rules' => ($company ? 'required' : 'permit_empty') . '|valid_company_id[billing_country_code]'],
            'tax_id'               => ['label' => 'Checkout.fields.tax_id', 'rules' => 'permit_empty|valid_tax_id[billing_country_code]'],
            'vat_id'               => ['label' => 'Checkout.fields.vat_id', 'rules' => 'permit_empty|valid_vat_id[billing_country_code]'],
            'ship_to_billing'      => ['label' => 'Checkout.fields.ship_to_billing', 'rules' => 'permit_empty|in_list[1]'],
            'shipping_method_code' => ['label' => 'Checkout.fields.shipping_method_code', 'rules' => 'required|max_length[64]|alpha_dash'],
            'payment_method_code'  => ['label' => 'Checkout.fields.payment_method_code', 'rules' => 'required|max_length[64]|alpha_dash'],
            'note'                 => ['label' => 'Checkout.fields.note', 'rules' => 'permit_empty|max_length[1000]'],
            'terms'                => ['label' => 'Checkout.fields.terms', 'rules' => 'required|in_list[1]', 'errors' => [
                'required' => 'Checkout.messages.terms',
                'in_list'  => 'Checkout.messages.terms',
            ]],
            'marketing_consent' => ['label' => 'Checkout.fields.marketing_consent', 'rules' => 'permit_empty|in_list[1]'],
        ];

        if ($shipping) {
            $rules += [
                'shipping_name'         => ['label' => 'Checkout.fields.name', 'rules' => 'required|max_length[191]'],
                'shipping_company'      => ['label' => 'Checkout.fields.company_name', 'rules' => 'permit_empty|max_length[191]'],
                'shipping_street'       => ['label' => 'Checkout.fields.street', 'rules' => 'required|max_length[191]'],
                'shipping_city'         => ['label' => 'Checkout.fields.city', 'rules' => 'required|max_length[191]'],
                'shipping_zip'          => ['label' => 'Checkout.fields.zip', 'rules' => 'required|valid_zip[shipping_country_code]'],
                'shipping_country_code' => ['label' => 'Checkout.fields.country_code', 'rules' => 'required|valid_country_code'],
                'shipping_phone'        => ['label' => 'Checkout.fields.phone', 'rules' => 'permit_empty|' . self::PHONE_RULE],
            ];
        }

        foreach ($rules as $field => $rule) {
            $rules[$field]['errors'] = ($rule['errors'] ?? []) + self::messages($field);
        }

        return $rules;
    }

    /**
     * Postal code patterns per country for the browser (JavaScript regex
     * source, whole value), and the fallback for other countries under ''.
     *
     * @return array<string, string>
     */
    public static function zipPatterns(): array
    {
        $toJs     = static fn (string $php): string => (string) preg_replace(['#^/\\\\A#', '#\\\\z/$#'], ['^', '$'], $php);
        $patterns = ['' => $toJs(CustomerRules::ZIP_FALLBACK_PATTERN)];

        foreach (config(CustomersConfig::class)->postalCodePatterns as $country => $pattern) {
            $patterns[$country] = '^' . $pattern . '$';
        }

        return $patterns;
    }

    /**
     * What the browser needs to check the business ids (company_id, tax_id,
     * vat_id) of each billing country: the pattern, the placeholder and
     * the message, see BusinessIdFormatInterface. Countries whose ids look
     * like the generic ones are left out; the generic ones are under ''.
     *
     * @param list<string> $countries ISO 3166-1 alpha-2
     *
     * @return array<string, array<string, array{pattern: string|null, example: string, message: string}>>
     */
    public static function businessIds(array $countries): array
    {
        $formats = new BusinessIdFormats();
        $generic = $formats->describe(null);
        $out     = ['' => $generic];

        foreach ($countries as $country) {
            $fields = $formats->describe($country);

            if ($fields !== $generic) {
                $out[$country] = $fields;
            }
        }

        return $out;
    }

    /**
     * Plain, human messages of a field, the same in the browser and on the
     * server: one when it is empty, one when it has the wrong form, one
     * when it is too long.
     *
     * @return array<string, string> rule name => message
     */
    public static function messages(string $field): array
    {
        $key = self::MESSAGE_KEYS[$field] ?? null;

        if ($key === null) {
            return [];
        }

        $invalid = lang('Checkout.messages.' . $key . '.invalid');
        $out     = [
            'required'   => lang('Checkout.messages.' . $key . '.required'),
            'max_length' => lang('Checkout.messages.tooLong'),
        ];

        if ($invalid !== 'Checkout.messages.' . $key . '.invalid') {
            // The business ids are not here: their message depends on the
            // country and comes from its format (businessIds()).
            foreach (['valid_email', 'regex_match', 'valid_zip', 'valid_country_code', 'alpha_dash'] as $rule) {
                $out[$rule] = $invalid;
            }
        }

        return $out;
    }

    /**
     * Validated input to CheckoutData. Unticked company details are
     * dropped; "same as billing" copies the billing address.
     *
     * @param array<string, string> $input normalised, validated input
     */
    public static function toData(
        array $input,
        string $termsVersion,
        ?int $userId,
        ?string $ipAddress,
        string $locale,
    ): CheckoutData {
        $company = $input['is_company'] === '1';
        $name    = trim($input['first_name'] . ' ' . $input['last_name']);
        $billing = [
            'name'         => $name,
            'company'      => $company ? $input['company_name'] : '',
            'street'       => $input['billing_street'],
            'city'         => $input['billing_city'],
            'zip'          => $input['billing_zip'],
            'country_code' => $input['billing_country_code'],
            'phone'        => $input['phone'],
        ];
        $shipping = $input['ship_to_billing'] === '1' ? $billing : [
            'name'         => $input['shipping_name'],
            'company'      => $input['shipping_company'],
            'street'       => $input['shipping_street'],
            'city'         => $input['shipping_city'],
            'zip'          => $input['shipping_zip'],
            'country_code' => $input['shipping_country_code'],
            'phone'        => $input['shipping_phone'] !== '' ? $input['shipping_phone'] : $input['phone'],
        ];

        return new CheckoutData(
            email: $input['email'],
            phone: $input['phone'],
            firstName: $input['first_name'],
            lastName: $input['last_name'],
            billingAddress: $billing,
            shippingAddress: $shipping,
            shippingMethodCode: $input['shipping_method_code'],
            paymentMethodCode: $input['payment_method_code'],
            termsVersion: $termsVersion,
            termsAccepted: $input['terms'] === '1',
            marketingConsent: $input['marketing_consent'] === '1',
            companyName: $company ? self::nullable($input['company_name']) : null,
            companyId: $company ? self::nullable($input['company_id']) : null,
            taxId: $company ? self::nullable($input['tax_id']) : null,
            vatId: $company ? self::nullable($input['vat_id']) : null,
            note: self::nullable($input['note']),
            userId: $userId,
            ipAddress: $ipAddress,
            locale: $locale,
        );
    }

    private static function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
