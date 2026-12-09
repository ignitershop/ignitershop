<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Database\Seeds;

use CodeIgniter\Database\Seeder;
use IgniterShop\Payments\Drivers\BankTransfer;
use IgniterShop\Payments\Drivers\CashOnDelivery;
use IgniterShop\Payments\Models\PaymentMethodModel;
use RuntimeException;

/**
 * Default payment methods. Safe to run repeatedly: existing codes are skipped.
 */
class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $model = model(PaymentMethodModel::class, false);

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
        return [
            [
                'code'      => 'bank_transfer',
                'driver'    => BankTransfer::CODE,
                'fee_gross' => 0,
                'config'    => null,
                // Prepayment works with every shipping method.
                'allowed_shipping_codes' => null,
                'is_active'              => 1,
                'position'               => 1,
                'translations'           => $this->translations('Payments.seed.bankTransfer'),
            ],
            [
                'code'      => 'cash_on_delivery',
                'driver'    => CashOnDelivery::CODE,
                'fee_gross' => 150,
                'config'    => null,
                // The courier collects the money. Not with personal pickup,
                // where the seller would take cash; a carrier integration that
                // collects it adds its own methods in its seeder.
                'allowed_shipping_codes' => json_encode(['courier'], JSON_THROW_ON_ERROR),
                'is_active'              => 1,
                'position'               => 2,
                'translations'           => $this->translations('Payments.seed.cashOnDelivery'),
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
