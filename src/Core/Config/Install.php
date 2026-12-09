<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * What `php spark app:init` puts into a new shop after the migrations:
 * the base data every shop needs. Each seeder is idempotent
 * (it skips what exists and never overwrites edits), so app:init can run
 * on every deploy.
 *
 * The platform's seeders sit under named keys and hold neutral data that
 * fits a shop in any country. A Registrar (of a country pack or of the
 * installation) replaces one by returning the same key, and adds its own
 * without a key:
 *
 *     public static function Install(): array
 *     {
 *         return ['seeders' => [
 *             // instead of the platform's zero-rate tax class
 *             'tax' => \Acme\CountryPack\Database\Seeds\VatRateSeeder::class,
 *             // on top of the platform's
 *             \App\Database\Seeds\ShopDefaults::class,
 *         ]];
 *     }
 *
 * (arrays are merged with array_merge(): a named key is replaced in its
 * place, a value without a key is appended). The seeders run in the order
 * of the list; one whose class does not exist is skipped. The keyed ones
 * below therefore always run first and in this order (an appended carrier
 * seeder may rely on the payment methods), the appended ones after them in
 * the order the Registrars were merged, so they must not rely on each other.
 *
 * An add-on (a gateway, a carrier) adds its seeder under its own new key,
 * e.g. `'acme' => \Acme\Carrier\Database\Seeds\MethodSeeder::class`:
 * it lands after the platform's, an installation listing the same key
 * does not run it twice, and an installation that does not want it returns
 * the key with an empty string, which is skipped.
 */
class Install extends BaseConfig
{
    /**
     * @var array<int|string, class-string>
     */
    public array $seeders = [
        // One zero-rate tax class, so products can be created. A country
        // pack replaces it with the country's rates.
        'tax' => 'IgniterShop\Tax\Database\Seeds\TaxClassSeeder',
        // Payment and shipping methods that need no outside service
        'payments' => 'IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder',
        'shipping' => 'IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder',
        // Placeholder legal pages, to be replaced before launch. A country
        // pack replaces them with placeholders that follow its law.
        'legalPages' => 'IgniterShop\Pages\Database\Seeds\LegalPagesSeeder',
    ];
}
