<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Entities;

use CodeIgniter\Entity\Entity;
use Michalsn\CodeIgniterTranslatable\Traits\TranslatableEntity;

/**
 * @property list<string>|null         $allowed_shipping_codes
 * @property string                    $code
 * @property array<string, mixed>|null $config
 * @property string                    $driver
 * @property int                       $fee_gross
 * @property int                       $id
 * @property bool                      $is_active
 * @property int                       $position
 */
class PaymentMethod extends Entity
{
    use TranslatableEntity;

    protected $dates = ['created_at', 'updated_at'];
    protected $casts = [
        'id'                     => '?integer',
        'fee_gross'              => 'integer',
        'allowed_shipping_codes' => '?json-array',
        'config'                 => '?json-array',
        'is_active'              => 'boolean',
        'position'               => 'integer',
    ];

    public function feeGross(): int
    {
        return (int) $this->__get('fee_gross');
    }

    /**
     * Codes of the shipping methods this payment method can be combined
     * with; null allows every shipping method.
     *
     * @return list<string>|null
     */
    public function allowedShippingCodes(): ?array
    {
        $codes = $this->__get('allowed_shipping_codes');

        return is_array($codes) ? array_values(array_filter($codes, is_string(...))) : null;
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
     * Code of the driver, a key of Config\Payments::$drivers.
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
