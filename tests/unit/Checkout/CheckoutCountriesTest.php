<?php

declare(strict_types=1);

namespace Tests\Unit\Checkout;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Checkout\Libraries\CheckoutCountries;
use IgniterShop\Customers\Validation\CustomerRules;

/**
 * @internal
 */
final class CheckoutCountriesTest extends CIUnitTestCase
{
    public function testThePlatformHasNoCountryOfItsOwn(): void
    {
        $defaults = get_class_vars(CheckoutConfig::class);

        $this->assertSame('', $defaults['defaultCountry']);
        $this->assertSame([], $defaults['countries']);
    }

    public function testAShopWithoutAHomeCountryOffersEveryCountryAndPreselectsNone(): void
    {
        $countries = $this->countries([], '', '');

        $this->assertSame(CustomerRules::COUNTRY_CODES, $countries->codes());
        $this->assertSame('', $countries->default());

        // The full list is sorted by name in the visitor's language.
        $names = array_values($countries->options('en'));
        $this->assertCount(249, $names);
        $this->assertSame('Afghanistan', $names[0]);
        $this->assertLessThan(array_search('Germany', $names, true), array_search('Georgia', $names, true));
    }

    public function testTheHomeCountryIsOfferedAndPreselected(): void
    {
        $countries = $this->countries([], '', 'de');

        $this->assertSame(['DE'], $countries->codes());
        $this->assertSame('DE', $countries->default());
        $this->assertSame(['DE' => 'Germany'], $countries->options('en'));
        $this->assertSame(['DE' => 'Nemecko'], $countries->options('sk'));
    }

    public function testConfiguredCountriesKeepTheirOrder(): void
    {
        $countries = $this->countries(['de', 'AT', 'CH', 'AT', 'nonsense'], '', 'AT');

        $this->assertSame(['DE', 'AT', 'CH'], $countries->codes());
        $this->assertSame('AT', $countries->default());
        $this->assertSame(['DE', 'AT', 'CH'], array_keys($countries->options('en')));
    }

    public function testTheDefaultIsLeftToTheCustomerWhenTheHomeCountryIsNotOffered(): void
    {
        $this->assertSame('', $this->countries(['DE', 'AT'], '', 'CH')->default());
        $this->assertSame('', $this->countries(['DE', 'AT'], '', '')->default());
        $this->assertSame('DE', $this->countries(['DE'], '', 'CH')->default());
    }

    public function testAConfiguredDefaultWins(): void
    {
        $this->assertSame('AT', $this->countries(['DE', 'AT'], 'at', 'DE')->default());
    }

    public function testACountryAlreadyOnTheFormStaysSelectable(): void
    {
        $options = $this->countries(['DE'], '', 'DE')->options('en', ['fr', '', 'DE']);

        $this->assertSame(['DE' => 'Germany', 'FR' => 'France'], $options);
    }

    /**
     * @param list<string> $offered
     */
    private function countries(array $offered, string $default, string $home): CheckoutCountries
    {
        $config                 = new CheckoutConfig();
        $config->countries      = $offered;
        $config->defaultCountry = $default;

        return new CheckoutCountries($config, $home);
    }
}
