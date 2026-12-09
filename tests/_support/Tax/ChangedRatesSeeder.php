<?php

declare(strict_types=1);

namespace Tests\Support\Tax;

use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Override;

/**
 * TaxRatesSeeder after a change of the law: the standard rate has an
 * earlier and a later row as well, listed out of order.
 */
class ChangedRatesSeeder extends TaxRatesSeeder
{
    #[Override]
    protected function rates(): array
    {
        return [
            ['code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => '25.00', 'valid_from' => '2027-01-01'],
            ...parent::rates(),
            ['code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => '20.00', 'valid_from' => '2020-01-01'],
        ];
    }
}
