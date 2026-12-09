<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\Gtin;
use IgniterShop\Catalog\Libraries\Specs;

/**
 * @internal
 */
final class SpecsAndGtinTest extends CIUnitTestCase
{
    public function testSpecsAreParsedLineByLine(): void
    {
        $this->assertSame([
            ['name' => 'Materiál', 'value' => 'hliník'],
            ['name' => 'Čas', 'value' => '10:30'],
            ['name' => '', 'value' => 'Vyrobené ručne'],
        ], Specs::parse("Materiál: hliník\r\n\n  Čas: 10:30\nVyrobené ručne\n"));
        $this->assertSame([], Specs::parse(''));
    }

    public function testSpecsAreFormattedFromPairs(): void
    {
        $this->assertSame("Materiál: hliník\nRozmer: 1 × 2", Specs::format([['Materiál', 'hliník'], ['Rozmer', '1 × 2'], ['Prázdne', '']]));
        // A colon in a name would split the line differently
        $this->assertSame('Typ pera: guľôčkové', Specs::format([['Typ: pera', 'guľôčkové']]));
    }

    public function testGtinCheckDigit(): void
    {
        $this->assertTrue(Gtin::isValid('5996425916680'));
        $this->assertTrue(Gtin::isValid('96385074'));
        $this->assertTrue(Gtin::isValid('036000291452'));
        $this->assertFalse(Gtin::isValid('5996425916681'));
        $this->assertFalse(Gtin::isValid('59964259166'));
        $this->assertFalse(Gtin::isValid('599642591668a'));
        $this->assertFalse(Gtin::isValid(''));
    }
}
