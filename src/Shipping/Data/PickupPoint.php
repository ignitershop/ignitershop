<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

/**
 * A pickup point (a parcel shop or a box) in the same shape for every
 * carrier: stored on the cart and snapshotted on the order as JSON
 * (toArray()). `meta` holds what only the carrier needs to address the
 * point, e.g. a partner network and its point code.
 */
final readonly class PickupPoint
{
    public const string TYPE_POINT   = 'point';
    public const string TYPE_BOX     = 'box';
    public const string TYPE_PARTNER = 'partner';

    /**
     * @param string                $carrier     code of the carrier (CarrierInterface::code())
     * @param string                $id          the carrier's id of the point
     * @param string                $countryCode ISO 3166-1 alpha-2, upper case
     * @param string                $type        TYPE_POINT, TYPE_BOX or TYPE_PARTNER
     * @param array<string, string> $meta        carrier specific keys
     */
    public function __construct(
        public string $carrier,
        public string $id,
        public string $name,
        public string $street,
        public string $city,
        public string $zip,
        public string $countryCode,
        public string $type = self::TYPE_POINT,
        public array $meta = [],
    ) {
    }

    /**
     * From a stored snapshot; null when it is not a pickup point.
     *
     * @param array<array-key, mixed>|null $data
     */
    public static function fromArray(?array $data): ?self
    {
        if ($data === null) {
            return null;
        }

        $string = static fn (string $key): string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
        $meta   = [];

        foreach (is_array($data['meta'] ?? null) ? $data['meta'] : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $meta[$key] = (string) $value;
            }
        }

        if ($string('carrier') === '' || $string('id') === '') {
            return null;
        }

        return new self(
            carrier: $string('carrier'),
            id: $string('id'),
            name: $string('name'),
            street: $string('street'),
            city: $string('city'),
            zip: $string('zip'),
            countryCode: strtoupper($string('country_code')),
            type: $string('type') !== '' ? $string('type') : self::TYPE_POINT,
            meta: $meta,
        );
    }

    /**
     * @return array{carrier: string, id: string, type: string, name: string, street: string, city: string, zip: string, country_code: string, meta: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'carrier'      => $this->carrier,
            'id'           => $this->id,
            'type'         => $this->type,
            'name'         => $this->name,
            'street'       => $this->street,
            'city'         => $this->city,
            'zip'          => $this->zip,
            'country_code' => $this->countryCode,
            'meta'         => $this->meta,
        ];
    }

    public function meta(string $key): string
    {
        return $this->meta[$key] ?? '';
    }

    /**
     * "Street 1, 12345 City".
     */
    public function addressLine(): string
    {
        return trim($this->street . ', ' . trim($this->zip . ' ' . $this->city), ', ');
    }
}
