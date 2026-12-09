<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Entities;

use CodeIgniter\Entity\Entity;
use IgniterShop\Shipping\Data\CartSummary;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * @property string                    $code
 * @property array<string, mixed>|null $config
 * @property list<string>|null         $countries
 * @property string                    $driver
 * @property int|null                  $free_from_gross
 * @property int                       $id
 * @property bool                      $is_active
 * @property int|null                  $max_order_gross
 * @property int|null                  $max_weight_g
 * @property int|null                  $min_order_gross
 * @property int                       $position
 * @property int                       $price_gross
 */
class ShippingMethod extends Entity
{
    use TranslatableEntity;

    protected $dates = ['created_at', 'updated_at'];
    protected $casts = [
        'id'              => '?integer',
        'price_gross'     => 'integer',
        'free_from_gross' => '?integer',
        'min_order_gross' => '?integer',
        'max_order_gross' => '?integer',
        'max_weight_g'    => '?integer',
        'countries'       => '?json-array',
        'config'          => '?json-array',
        'is_active'       => 'boolean',
        'position'        => 'integer',
    ];

    public function priceGross(): int
    {
        return (int) $this->__get('price_gross');
    }

    public function freeFromGross(): ?int
    {
        $value = $this->__get('free_from_gross');

        return $value === null ? null : (int) $value;
    }

    public function minOrderGross(): ?int
    {
        return $this->nullableInt('min_order_gross');
    }

    public function maxOrderGross(): ?int
    {
        return $this->nullableInt('max_order_gross');
    }

    public function maxWeightGrams(): ?int
    {
        return $this->nullableInt('max_weight_g');
    }

    /**
     * ISO 3166-1 alpha-2 codes the method ships to; null ships anywhere.
     *
     * @return list<string>|null
     */
    public function countries(): ?array
    {
        $countries = $this->__get('countries');

        if (! is_array($countries)) {
            return null;
        }

        $codes = array_values(array_filter($countries, is_string(...)));

        return $codes === [] ? null : $codes;
    }

    /**
     * Whether the cart meets the method's constraints: order value range
     * (on the gross subtotal of the lines), heaviest cart and destination
     * country. These hold for every driver; a driver may add its own checks.
     *
     * The country is checked only with $checkCountry, which ShippingService
     * sets from the driver's requiresAddress(): a pickup has no destination.
     * While the address is unknown the country check passes; checkout and
     * placement quote again with the real country.
     */
    public function acceptsCart(CartSummary $cart, bool $checkCountry = true): bool
    {
        $min = $this->minOrderGross();
        $max = $this->maxOrderGross();

        if (($min !== null && $cart->subtotalGross < $min) || ($max !== null && $cart->subtotalGross > $max)) {
            return false;
        }

        $maxWeight = $this->maxWeightGrams();

        if ($maxWeight !== null && $cart->weightGrams > $maxWeight) {
            return false;
        }

        $countries = $this->countries();

        return ! $checkCountry || $countries === null || $cart->countryCode === null || in_array($cart->countryCode, $countries, true);
    }

    /**
     * Driver specific settings from the `config` JSON column.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $config = $this->__get('config');

        return is_array($config) ? $config : [];
    }

    /**
     * Code of the driver, a key of Config\Shipping::$drivers.
     */
    public function driverCode(): string
    {
        return (string) $this->__get('driver');
    }

    public function isActive(): bool
    {
        return $this->__get('is_active') === true;
    }

    /**
     * Name in the loaded locale, falling back to the code.
     */
    public function name(): string
    {
        return $this->translatedField('name') ?? (string) $this->__get('code');
    }

    public function description(): ?string
    {
        return $this->translatedField('description');
    }

    private function nullableInt(string $field): ?int
    {
        $value = $this->__get($field);

        return $value === null ? null : (int) $value;
    }

    private function translatedField(string $field): ?string
    {
        $translations = $this->attributes['translations'] ?? [];

        if (! is_array($translations) || $translations === []) {
            return null;
        }

        $locale      = is_cli() ? config('App')->defaultLocale : service('request')->getLocale();
        $translation = $translations[$locale] ?? reset($translations);

        $value = is_array($translation) ? ($translation[$field] ?? null) : ($translation->{$field} ?? null);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
