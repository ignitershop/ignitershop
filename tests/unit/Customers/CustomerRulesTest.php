<?php

declare(strict_types=1);

namespace Tests\Unit\Customers;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Validation\ValidationInterface;
use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Validation\CustomerRules;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Customers\DigitsBusinessIdFormat;

/**
 * @internal
 */
final class CustomerRulesTest extends CIUnitTestCase
{
    private ValidationInterface $validation;

    protected function setUp(): void
    {
        parent::setUp();

        Factories::reset('config');

        // Pinned, so a country pack installed next to the platform changes nothing here.
        $config                     = new CustomersConfig();
        $config->businessIdFormats  = ['XA' => DigitsBusinessIdFormat::class];
        $config->postalCodePatterns = ['XA' => '\d{3} ?\d{2}'];
        Factories::injectMock('config', CustomersConfig::class, $config);

        $this->validation = service('validation', null, false);
    }

    public function testRuleSetIsRegisteredThroughModuleRegistrar(): void
    {
        $this->assertContains(CustomerRules::class, config('Validation')->ruleSets);
    }

    #[DataProvider('provideGenericBusinessIds')]
    public function testGenericBusinessIds(string $field, ?string $country, string $value, bool $expected): void
    {
        $this->validation->setRules([$field => 'valid_' . $field . '[country_code]']);

        $this->assertSame($expected, $this->validation->run([$field => $value, 'country_code' => $country]));
    }

    /**
     * @return iterable<string, array{string, string|null, string, bool}>
     */
    public static function provideGenericBusinessIds(): iterable
    {
        yield 'company id, digits' => ['company_id', 'DE', '12345678', true];

        yield 'company id, register number' => ['company_id', 'DE', 'HRB 123456 B', true];

        yield 'company id, unknown country' => ['company_id', null, '12345678', true];

        yield 'company id, one character' => ['company_id', 'DE', '1', false];

        yield 'company id, 21 characters' => ['company_id', 'DE', '123456789012345678901', false];

        yield 'company id, markup' => ['company_id', 'DE', '<b>1234</b>', false];

        yield 'company id, leading space' => ['company_id', 'DE', ' 12345678', false];

        yield 'company id, trailing newline' => ['company_id', 'DE', "12345678\n", false];

        yield 'tax id, slashes' => ['tax_id', 'DE', '12/345/67890', true];

        yield 'tax id, Czech' => ['tax_id', 'CZ', 'CZ12345678', true];

        yield 'tax id, ends with a separator' => ['tax_id', 'CZ', '12345678-', false];

        yield 'VAT id, German' => ['vat_id', 'DE', 'DE123456789', true];

        yield 'VAT id, Czech' => ['vat_id', 'CZ', 'CZ12345678', true];

        yield 'VAT id, Dutch with letters' => ['vat_id', 'NL', 'NL123456789B01', true];

        yield 'VAT id, Greece uses EL' => ['vat_id', 'GR', 'EL123456789', true];

        yield 'VAT id, Greece with its ISO code' => ['vat_id', 'GR', 'GR123456789', false];

        yield 'VAT id, prefix of another country' => ['vat_id', 'DE', 'CZ12345678', false];

        yield 'VAT id, no prefix' => ['vat_id', 'DE', '123456789', false];

        yield 'VAT id, lower case prefix' => ['vat_id', 'DE', 'de123456789', false];

        yield 'VAT id, too long' => ['vat_id', 'DE', 'DE1234567890123', false];

        yield 'VAT id, country code in lower case' => ['vat_id', 'de', 'DE123456789', true];

        yield 'VAT id, outside the EU' => ['vat_id', 'CH', 'CHE-123.456.789', true];

        yield 'VAT id, unknown country' => ['vat_id', null, 'DE123456789', true];

        yield 'VAT id, not a country code' => ['vat_id', 'Germany', '12-3456789', true];

        yield 'VAT id, trailing newline' => ['vat_id', 'DE', "DE123456789\n", false];
    }

    public function testACountryWithARegisteredFormatUsesIt(): void
    {
        $this->validation->setRules([
            'company_id' => 'valid_company_id[country_code]',
            'vat_id'     => 'valid_vat_id[country_code]',
        ]);

        $this->assertTrue($this->validation->run(['company_id' => '12345', 'vat_id' => '54321', 'country_code' => 'XA']));
        $this->assertFalse($this->validation->run(['company_id' => '12345678', 'vat_id' => 'XA12345', 'country_code' => 'XA']));
        $this->assertSame(['company_id' => 'Five digits: company_id', 'vat_id' => 'Five digits: vat_id'], $this->validation->getErrors());
    }

    #[DataProvider('provideCountryCodes')]
    public function testCountryCodes(string $value, bool $expected): void
    {
        $this->validation->setRules(['country_code' => 'valid_country_code']);

        $this->assertSame($expected, $this->validation->run(['country_code' => $value]));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideCountryCodes(): iterable
    {
        yield 'Slovakia' => ['SK', true];

        yield 'Czechia' => ['CZ', true];

        yield 'Austria' => ['AT', true];

        yield 'lower case' => ['sk', false];

        yield 'not assigned' => ['XX', false];

        yield 'alpha-3' => ['SVK', false];

        yield 'empty' => ['', false];
    }

    public function testCountryListHasAllAssignedCodes(): void
    {
        $this->assertCount(249, CustomerRules::COUNTRY_CODES);
        $this->assertSame(CustomerRules::COUNTRY_CODES, array_values(array_unique(CustomerRules::COUNTRY_CODES)));
    }

    #[DataProvider('provideZipFollowsCountry')]
    public function testZipFollowsCountry(string $country, string $zip, bool $expected): void
    {
        $this->validation->setRules(['zip' => 'valid_zip[country_code]']);

        $this->assertSame($expected, $this->validation->run(['zip' => $zip, 'country_code' => $country]));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideZipFollowsCountry(): iterable
    {
        yield 'configured, with space' => ['XA', '12345', true];

        yield 'configured, without space' => ['XA', '12345', true];

        yield 'configured, too short' => ['XA', '8110', false];

        yield 'configured, letters' => ['XA', '811 0A', false];

        yield 'configured, two spaces' => ['XA', '811  01', false];

        yield 'configured, trailing newline' => ['XA', "12345\n", false];

        yield 'AT four digits' => ['AT', '1010', true];

        yield 'GB postcode' => ['GB', 'SW1A 1AA', true];

        yield 'other country garbage' => ['DE', '<script>', false];

        yield 'other country empty' => ['DE', '', false];
    }

    public function testZipWithoutCountryUsesLooseCheck(): void
    {
        $this->validation->setRules(['zip' => 'valid_zip[country_code]']);

        $this->assertTrue($this->validation->run(['zip' => '12345']));
    }

    public function testGenericMessagesComeFromTheModuleLanguageFile(): void
    {
        $this->validation->setRules([
            'company_id' => 'valid_company_id[country_code]',
            'vat_id'     => 'valid_vat_id[country_code]',
        ]);
        $this->validation->run(['company_id' => '1', 'vat_id' => '1', 'country_code' => 'GR']);

        $this->assertSame(lang('Customers.validation.company_id'), $this->validation->getError('company_id'));
        $this->assertNotSame('Customers.validation.company_id', $this->validation->getError('company_id'));
        $this->assertSame(lang('Customers.validation.vat_id_prefixed', ['EL']), $this->validation->getError('vat_id'));
        $this->assertStringContainsString('EL123456789', $this->validation->getError('vat_id'));
    }
}
