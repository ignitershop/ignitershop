<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\OfferedCountries;

/**
 * @internal
 */
final class OfferedCountriesTest extends CIUnitTestCase
{
    public function testConfiguredCountriesKeepTheirOrder(): void
    {
        $this->assertSame(['CZ', 'SK'], OfferedCountries::codes([' cz', 'SK', 'cz', 'Slovakia', ''], 'DE'));
    }

    public function testWithoutConfiguredCountriesTheHomeCountryIsOffered(): void
    {
        $this->assertSame(['SK'], OfferedCountries::codes([], 'sk'));
    }

    public function testWithoutBothEveryCountryIsOffered(): void
    {
        $this->assertNull(OfferedCountries::codes([], ''));
        $this->assertNull(OfferedCountries::codes([], 'nonsense'));
    }
}
