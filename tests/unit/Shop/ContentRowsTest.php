<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\Services\AboutSettings;
use IgniterShop\Shop\Services\ContentSettings;
use IgniterShop\Shop\Services\HomeSettings;

/**
 * Rows of the `lines` fields joined into the stored lines and split back.
 *
 * @internal
 */
final class ContentRowsTest extends CIUnitTestCase
{
    public function testJoinAndSplitAreEachOthersReverse(): void
    {
        $rows = [
            ['Jana Demo', 'návrhy', '555 0100', ''],
            ['Peter Demo', '', '', 'assets/about/peter.jpg'],
        ];

        $text = ContentSettings::joinRows($rows);

        $this->assertSame("Jana Demo | návrhy | 555 0100 |\nPeter Demo |  |  | assets/about/peter.jpg", $text);
        $this->assertSame($rows, ContentSettings::splitRows($text, 4));
        // The storefront reads the same lines
        $this->assertSame($rows, AboutSettings::splitLines($text, 4));
    }

    public function testEmptyRowsAreLeftOutAndOneColumnIsStoredAsItIs(): void
    {
        $this->assertSame("Darčeky\nHračky", ContentSettings::joinRows([['Darčeky'], [''], ['Hračky']]));
        $this->assertSame([['Darčeky'], ['Hračky']], ContentSettings::splitRows("Darčeky\r\n\r\n Hračky ", 1));
        $this->assertSame('', ContentSettings::joinRows([]));
        $this->assertSame([], ContentSettings::splitRows('', 2));
    }

    public function testSplitKeepsCellsOfLinesWithTheWrongCount(): void
    {
        $this->assertSame([['2010', 'rok | navyše'], ['bez popisu', '']], ContentSettings::splitRows("2010 | rok | navyše\nbez popisu", 2));
    }

    public function testRowsFromInputFollowTheColumnsAndTheOrderSent(): void
    {
        $rows = AboutSettings::rowsFromInput('people', [
            'n1' => ['photo' => '/assets/a.jpg', 'name' => " Eva \n Demo ", 'role' => 'x', 'unknown' => 'y'],
            0    => ['name' => '', 'role' => '', 'phone' => '', 'photo' => ''],
            1    => 'not a row',
        ]);

        $this->assertSame(['n1' => ['Eva Demo', 'x', '', 'assets/a.jpg']], $rows);
        $this->assertSame([], AboutSettings::rowsFromInput('people', 'text'));
    }

    public function testRowErrors(): void
    {
        $this->assertNull(AboutSettings::rowErrors('people', [['Jana', '', '', 'assets/a.jpg']]));
        $this->assertSame(lang('Shop.rows.errors.separator', [2]), AboutSettings::rowErrors('steps', [['A', 'b'], ['C', 'd | e']]));
        $this->assertSame(lang('Shop.rows.errors.first', [1]), AboutSettings::rowErrors('stats', [['', 'rok']]));
        $this->assertSame(lang('Shop.rows.errors.image', [1]), AboutSettings::rowErrors('people', [['Jana', '', '', '../x.jpg']]));
        $this->assertSame(lang('Shop.rows.errors.url', [1]), HomeSettings::rowErrors('instagramPosts', [['assets/a.jpg', '/p/relative']]));
        $this->assertNull(HomeSettings::rowErrors('instagramPosts', [['assets/a.jpg', 'https://www.instagram.com/p/A/']]));
    }
}
