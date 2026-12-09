<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Settings\Validation\SettingsRules;
use IgniterShop\Testing\SampleIban;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class SettingsRulesTest extends CIUnitTestCase
{
    #[DataProvider('provideAcceptsValidIbans')]
    public function testAcceptsValidIbans(string $iban): void
    {
        $this->assertTrue(SettingsRules::isValidIban($iban));
        $this->assertTrue((new SettingsRules())->valid_iban($iban));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAcceptsValidIbans(): iterable
    {
        yield 'compact' => ['DE89370400440532013000'];

        yield 'grouped' => ['DE89 3704 0044 0532 0130 00'];

        yield 'lower case' => ['de89 3704 0044 0532 0130 00'];

        yield 'Czech' => ['CZ6508000000192000145399'];

        yield 'Belgian, unlisted length' => ['BE68539007547034'];
    }

    #[DataProvider('provideRejectsInvalidIbans')]
    public function testRejectsInvalidIbans(string $iban): void
    {
        $error = null;

        $this->assertFalse((new SettingsRules())->valid_iban($iban, $error));
        $this->assertSame(lang('Settings.validation.iban'), $error);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsInvalidIbans(): iterable
    {
        yield 'wrong check digits' => ['DE89370400440532013001'];

        yield 'swapped digits' => ['DE89370400440532010300'];

        yield 'German, too short' => ['DE8937040044053201300'];

        yield 'placeholder' => ['DE00 0000 0000 0000 0000 00'];

        yield 'no country' => ['89370400440532013000'];

        yield 'symbols' => ['DE89-3704-0044-0532-0130-00'];

        yield 'empty' => [''];
    }

    public function testAcceptsAGeneratedIbanAndRejectsItsInvalidCopy(): void
    {
        foreach (array_keys(SettingsRules::IBAN_LENGTHS) as $country) {
            $iban = SampleIban::generate($country, false);

            $this->assertTrue(SettingsRules::isValidIban($iban), $iban);
            $this->assertFalse(SettingsRules::isValidIban(SampleIban::invalid($iban)), $iban);
            $this->assertTrue(SettingsRules::isValidIban(SampleIban::generate($country)), $country);
        }
    }

    public function testFormatsIbanInGroupsOfFour(): void
    {
        $this->assertSame('DE89 3704 0044 0532 0130 00', SettingsRules::formatIban(' de8937040044 0532013000 '));

        $iban = SampleIban::generate(grouped: false);
        $this->assertSame(trim(chunk_split($iban, 4, ' ')), SettingsRules::formatIban(strtolower($iban)));
    }

    public function testBic(): void
    {
        $rules = new SettingsRules();

        $this->assertTrue($rules->valid_bic('DEMODEFF'));
        $this->assertTrue($rules->valid_bic('DEMODEFF001'));
        $this->assertFalse($rules->valid_bic('DEMODEF'));
        $this->assertFalse($rules->valid_bic('DEMO-DEFF'));
    }
}
