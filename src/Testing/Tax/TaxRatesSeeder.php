<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Tax;

use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;
use Override;

/**
 * The tax classes the platform's tests calculate with: three rates fixed
 * here, so the expected amounts depend neither on the platform's default
 * nor on a country pack the tests happen to run next to.
 */
class TaxRatesSeeder extends TaxClassSeeder
{
    #[Override]
    protected function rates(): array
    {
        return [
            ['code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => '23.00', 'valid_from' => '2025-01-01'],
            ['code' => 'reduced', 'name' => 'Tax.classes.reduced', 'rate' => '19.00', 'valid_from' => '2025-01-01'],
            ['code' => 'super_reduced', 'name' => 'Tax.classes.super_reduced', 'rate' => '5.00', 'valid_from' => '2025-01-01'],
        ];
    }
}
