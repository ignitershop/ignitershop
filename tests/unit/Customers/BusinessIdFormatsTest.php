<?php

declare(strict_types=1);

namespace Tests\Unit\Customers;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Enums\BusinessIdType;
use IgniterShop\Customers\Libraries\BusinessIdFormats;
use IgniterShop\Customers\Libraries\GenericBusinessIdFormat;
use InvalidArgumentException;
use stdClass;
use Tests\Support\Customers\DigitsBusinessIdFormat;

/**
 * @internal
 */
final class BusinessIdFormatsTest extends CIUnitTestCase
{
    public function testThePlatformRegistersNoCountryOfItsOwn(): void
    {
        $defaults = get_class_vars(CustomersConfig::class);

        $this->assertSame([], $defaults['businessIdFormats']);
        $this->assertSame([], $defaults['postalCodePatterns']);
    }

    public function testPicksTheRegisteredFormatAndFallsBackToTheGenericOne(): void
    {
        $formats = $this->formats(['XA' => DigitsBusinessIdFormat::class]);

        $this->assertInstanceOf(DigitsBusinessIdFormat::class, $formats->for('XA'));
        $this->assertInstanceOf(DigitsBusinessIdFormat::class, $formats->for(' xa '));
        $this->assertInstanceOf(GenericBusinessIdFormat::class, $formats->for('DE'));
        $this->assertInstanceOf(GenericBusinessIdFormat::class, $formats->for(null));
        $this->assertInstanceOf(GenericBusinessIdFormat::class, $formats->for('not a code'));
    }

    public function testRefusesAClassThatIsNotAFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->formats(['XA' => stdClass::class])->for('XA');
    }

    public function testDescribesTheFieldsForAForm(): void
    {
        $formats = $this->formats(['XA' => DigitsBusinessIdFormat::class]);

        $this->assertSame(
            ['pattern' => '\d{5}', 'example' => '12345', 'message' => 'Five digits: tax_id'],
            $formats->describe('XA')['tax_id'],
        );
        $this->assertSame(['company_id', 'tax_id', 'vat_id'], array_keys($formats->describe('DE')));
        $this->assertSame(['company_id' => '', 'tax_id' => '', 'vat_id' => 'DE123456789'], $formats->examples('DE'));
        $this->assertSame(['company_id' => '', 'tax_id' => '', 'vat_id' => ''], $formats->examples(null));
    }

    public function testTheGenericBrowserPatternAcceptsWhatTheServerAccepts(): void
    {
        $cases = [
            ['DE', BusinessIdType::CompanyId, 'HRB 123456 B'],
            ['DE', BusinessIdType::TaxId, '12/345/67890'],
            ['DE', BusinessIdType::VatId, 'DE123456789'],
            ['GR', BusinessIdType::VatId, 'EL123456789'],
            ['US', BusinessIdType::VatId, '12-3456789'],
        ];

        foreach ($cases as [$country, $type, $value]) {
            $format = new GenericBusinessIdFormat($country);

            $this->assertTrue($format->isValid($type, $value), $value);
            $this->assertMatchesRegularExpression('#^(?:' . $format->pattern($type) . ')$#', $value);
        }

        // The browser lets a lower-case prefix through: the server turns the VAT id to upper case.
        $german = new GenericBusinessIdFormat('DE');

        $this->assertMatchesRegularExpression('#^(?:' . $german->pattern(BusinessIdType::VatId) . ')$#', 'de123456789');
        $this->assertDoesNotMatchRegularExpression('#^(?:' . $german->pattern(BusinessIdType::VatId) . ')$#', 'CZ12345678');
    }

    /**
     * @param array<string, class-string> $registered
     */
    private function formats(array $registered): BusinessIdFormats
    {
        $config                    = new CustomersConfig();
        $config->businessIdFormats = $registered;

        return new BusinessIdFormats($config);
    }
}
