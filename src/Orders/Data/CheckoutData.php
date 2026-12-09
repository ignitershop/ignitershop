<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Data;

/**
 * What the customer filled in at checkout, already validated by the caller
 * (Checkout). OrderPlacementService copies it onto the order.
 *
 * Addresses are arrays with the keys of ADDRESS_FIELDS; missing keys are
 * empty strings. Company details belong to the billing address.
 */
final readonly class CheckoutData
{
    public const array ADDRESS_FIELDS = ['name', 'company', 'street', 'city', 'zip', 'country_code', 'phone'];

    public string $email;

    /**
     * @var array<string, string>
     */
    public array $billingAddress;

    /**
     * @var array<string, string>|null
     */
    public ?array $shippingAddress;

    /**
     * The order's language: snapshots, e-mails.
     */
    public string $locale;

    /**
     * @param array<string, mixed>      $billingAddress  name, street, city, zip, country_code (company and phone optional)
     * @param array<string, mixed>|null $shippingAddress null when the shipping method needs no address
     * @param string                    $termsVersion    version of the terms the customer accepted
     * @param int|null                  $userId          the signed-in user placing the order
     * @param string|null               $locale          the order's language; null: the shop's default
     */
    public function __construct(
        string $email,
        public string $phone,
        public string $firstName,
        public string $lastName,
        array $billingAddress,
        ?array $shippingAddress,
        public string $shippingMethodCode,
        public string $paymentMethodCode,
        public string $termsVersion,
        public bool $termsAccepted,
        public bool $marketingConsent = false,
        public ?string $companyName = null,
        public ?string $companyId = null,
        public ?string $taxId = null,
        public ?string $vatId = null,
        public ?string $note = null,
        public ?int $userId = null,
        public ?string $ipAddress = null,
        ?string $locale = null,
    ) {
        $this->locale          = $locale ?? config('App')->defaultLocale;
        $this->email           = mb_strtolower(trim($email));
        $this->billingAddress  = self::address($billingAddress);
        $this->shippingAddress = $shippingAddress === null ? null : self::address($shippingAddress);
    }

    /**
     * The billing address as stored on the order, with the company details.
     *
     * @return array<string, string>
     */
    public function billingSnapshot(): array
    {
        return [
            ...$this->billingAddress,
            'company'    => $this->companyName ?? $this->billingAddress['company'],
            'company_id' => $this->companyId ?? '',
            'tax_id'     => $this->taxId ?? '',
            'vat_id'     => $this->vatId ?? '',
            'phone'      => $this->billingAddress['phone'] !== '' ? $this->billingAddress['phone'] : $this->phone,
        ];
    }

    /**
     * Details a new customer record is created with (CustomerService).
     *
     * @return array<string, string|null>
     */
    public function customerDetails(): array
    {
        return [
            'first_name'   => $this->firstName,
            'last_name'    => $this->lastName,
            'phone'        => $this->phone,
            'company_name' => $this->companyName,
            'company_id'   => $this->companyId,
            'tax_id'       => $this->taxId,
            'vat_id'       => $this->vatId,
            // Not stored on the customer: the country whose format the ids are checked in.
            'billing_country_code' => $this->billingAddress['country_code'] !== '' ? $this->billingAddress['country_code'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $address
     *
     * @return array<string, string>
     */
    private static function address(array $address): array
    {
        $clean = [];

        foreach (self::ADDRESS_FIELDS as $field) {
            $value         = $address[$field] ?? '';
            $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        $clean['country_code'] = strtoupper($clean['country_code']);

        return $clean;
    }
}
