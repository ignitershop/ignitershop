<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\Currency;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class MoneyHelperTest extends CIUnitTestCase
{
    private const string NBSP = "\u{00A0}";

    protected function setUp(): void
    {
        parent::setUp();

        helper('money');
    }

    #[DataProvider('provideSlovak')]
    public function testSlovak(int $cents, string $expected): void
    {
        $this->assertSame($expected, format_money($cents, 'sk'));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideSlovak(): iterable
    {
        yield 'regular' => [1290, '12,90' . self::NBSP . '€'];

        yield 'zero' => [0, '0,00' . self::NBSP . '€'];

        yield 'cents only' => [5, '0,05' . self::NBSP . '€'];

        yield 'whole euros' => [2000, '20,00' . self::NBSP . '€'];

        yield 'thousands' => [123456, '1' . self::NBSP . '234,56' . self::NBSP . '€'];

        yield 'millions' => [123456789, '1' . self::NBSP . '234' . self::NBSP . '567,89' . self::NBSP . '€'];

        yield 'negative' => [-1290, '-12,90' . self::NBSP . '€'];
    }

    #[DataProvider('provideEnglish')]
    public function testEnglish(int $cents, string $expected): void
    {
        $this->assertSame($expected, format_money($cents, 'en'));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideEnglish(): iterable
    {
        yield 'regular' => [1290, '€12.90'];

        yield 'zero' => [0, '€0.00'];

        yield 'cents only' => [5, '€0.05'];

        yield 'thousands' => [123456, '€1,234.56'];

        yield 'negative' => [-1290, '-€12.90'];
    }

    public function testDefaultsToTheRequestLocale(): void
    {
        service('request')->setLocale('en');

        try {
            $this->assertSame('€12.90', format_money(1290));
        } finally {
            service('request')->setLocale(config('App')->defaultLocale);
        }
    }

    #[DataProvider('provideOtherCurrenciesFollowTheLocale')]
    public function testOtherCurrenciesFollowTheLocale(string $locale, string $currency, string $expected): void
    {
        $this->assertSame($expected, format_money(123456, $locale, $currency));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideOtherCurrenciesFollowTheLocale(): iterable
    {
        yield 'Czech crowns' => ['cs', 'CZK', '1' . self::NBSP . '234,56' . self::NBSP . 'Kč'];

        yield 'Polish zloty' => ['pl', 'PLN', '1' . self::NBSP . '234,56' . self::NBSP . 'zł'];

        yield 'US dollars' => ['en', 'USD', '$1,234.56'];

        yield 'German euro' => ['de', 'EUR', '1.234,56' . self::NBSP . '€'];
    }

    public function testTheShopCurrencyAndItsSymbolComeFromTheConfig(): void
    {
        $config         = new Currency();
        $config->code   = 'czk';
        $config->symbol = 'Kč';
        Factories::injectMock('config', Currency::class, $config);

        try {
            $this->assertSame('CZK', currency_code());
            // The configured symbol wins over the locale data (Slovak only knows "CZK")
            $this->assertSame('Kč', currency_symbol(null, 'sk'));
            $this->assertSame('12,90' . self::NBSP . 'Kč', format_money(1290, 'sk'));
            // Another currency keeps its own symbol
            $this->assertSame('€12.90', format_money(1290, 'en', 'EUR'));
        } finally {
            Factories::reset('config');
        }
    }
}
