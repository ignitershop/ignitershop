<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Libraries\PhoneLink;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class PhoneLinkTest extends CIUnitTestCase
{
    #[DataProvider('provideNumberKeepsDigitsAndTheLeadingPlus')]
    public function testNumberKeepsDigitsAndTheLeadingPlus(string $phone, string $number): void
    {
        $this->assertSame($number, PhoneLink::number($phone));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNumberKeepsDigitsAndTheLeadingPlus(): iterable
    {
        yield 'spaced' => ['+421 900 123 456', '+421900123456'];

        yield 'trunk zero in brackets' => ['+421 (0) 900 123 456', '+421900123456'];

        yield 'trunk zero with spaces' => ['+421 ( 0 ) 900/123-456', '+421900123456'];

        yield 'national' => ['0900 123 456', '0900123456'];

        yield 'brackets that are not a trunk zero' => ['+421 (2) 123 456', '+4212123456'];

        yield 'empty' => ['', ''];
    }

    public function testHrefIsNullWithoutANumber(): void
    {
        $this->assertSame('tel:+421900123456', PhoneLink::href('+421 (0) 900 123 456'));
        $this->assertNull(PhoneLink::href(' n/a '));
    }
}
