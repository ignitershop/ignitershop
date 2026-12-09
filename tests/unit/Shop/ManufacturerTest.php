<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\ViewModels\Manufacturer;

/**
 * @internal
 */
final class ManufacturerTest extends CIUnitTestCase
{
    public function testFromSellerBuildsTheAddress(): void
    {
        $manufacturer = Manufacturer::fromSeller([
            'companyName' => ' Ján Demo - DEMO ',
            'street'      => 'Market Street 7',
            'zip'         => '54321',
            'city'        => 'Lakeside',
            'countryCode' => 'SK',
            'email'       => 'store@example.com',
        ], 'sk');

        $this->assertSame('Ján Demo - DEMO', $manufacturer->name);
        $this->assertSame(['Market Street 7', '54321 Lakeside', 'Slovensko'], $manufacturer->addressLines);
        $this->assertSame('store@example.com', $manufacturer->email);
    }

    public function testMissingPartsAreLeftOut(): void
    {
        $manufacturer = Manufacturer::fromSeller(['companyName' => 'Demo Shop', 'countryCode' => 'SK', 'email' => null], 'en');

        $this->assertSame(['Slovakia'], $manufacturer->addressLines);
        $this->assertSame('', $manufacturer->email);
    }

    public function testUnknownCountryCodeIsShownAsIs(): void
    {
        $this->assertSame('QX', Manufacturer::countryName('qx', 'sk'));
    }
}
