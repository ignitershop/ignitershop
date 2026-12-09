<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Database\Seeds;

use CodeIgniter\Database\Seeder;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use RuntimeException;

/**
 * Default shipping methods; the prices are in minor units of the shop's
 * currency and are meant to be set in the admin. Safe to run repeatedly:
 * existing codes are skipped.
 */
class ShippingMethodSeeder extends Seeder
{
    public function run(): void
    {
        $model = model(ShippingMethodModel::class, false);

        foreach ($this->methods() as $method) {
            if ($model->where('code', $method['code'])->countAllResults() > 0) {
                continue;
            }

            if ($model->insert($method) === false) {
                throw new RuntimeException(implode(' ', $model->errors()));
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function methods(): array
    {
        // The courier starts as a domestic service: it delivers within the
        // seller's country (Settings), or anywhere while that is not set.
        $country = strtoupper(trim((string) setting('Seller.countryCode')));

        return [
            [
                'code'            => 'courier',
                'driver'          => FlatRate::CODE,
                'price_gross'     => 490,
                'free_from_gross' => 6000,
                'countries'       => preg_match('/\A[A-Z]{2}\z/', $country) === 1 ? json_encode([$country], JSON_THROW_ON_ERROR) : null,
                'config'          => null,
                'is_active'       => 1,
                'position'        => 1,
                'translations'    => $this->translations('Shipping.seed.courier'),
            ],
            [
                'code'            => 'pickup',
                'driver'          => Pickup::CODE,
                'price_gross'     => 0,
                'free_from_gross' => null,
                'config'          => null,
                'is_active'       => 1,
                'position'        => 2,
                'translations'    => $this->translations('Shipping.seed.pickup'),
            ],
        ];
    }

    /**
     * The name and description of a method in every language the shop
     * supports, from the language files; a language without them gets
     * the English text.
     *
     * @return array<string, array{name: string, description: string}>
     */
    private function translations(string $key): array
    {
        $translations = [];

        foreach (array_unique([config('App')->defaultLocale, ...config('App')->supportedLocales]) as $locale) {
            $translation = [];

            foreach (['name', 'description'] as $field) {
                $line                = $key . '.' . $field;
                $text                = lang($line, [], $locale);
                $translation[$field] = $text === $line ? lang($line, [], 'en') : $text;
            }

            $translations[$locale] = $translation;
        }

        return $translations;
    }
}
