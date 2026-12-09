<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\Slugger;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class SluggerTest extends CIUnitTestCase
{
    #[DataProvider('provideSlugify')]
    public function testSlugify(string $text, string $expected): void
    {
        $this->assertSame($expected, Slugger::slugify($text));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideSlugify(): iterable
    {
        return [
            'slovak diacritics'  => ['Čučoriedkový džem 250 g', 'cucoriedkovy-dzem-250-g'],
            'a with umlaut'      => ['Mäkký syr', 'makky-syr'],
            'all slovak letters' => ['áäčďéíĺľňóôŕšťúýž', 'aacdeillnoorstuyz'],
            'punctuation'        => ['  Tričko -- "Lúka"!  ', 'tricko-luka'],
            'already a slug'     => ['tricko-m', 'tricko-m'],
            'only symbols'       => ['!!!', ''],
            'uppercase'          => ['ŠÁL ZIMA', 'sal-zima'],
        ];
    }

    public function testLongSlugIsCutWithoutTrailingHyphen(): void
    {
        $slug = Slugger::slugify(str_repeat('ab ', 100));

        $this->assertLessThanOrEqual(Slugger::MAX_LENGTH, strlen($slug));
        $this->assertStringEndsNotWith('-', $slug);
    }

    public function testSuffixFitsTheMaximumLength(): void
    {
        $slug = Slugger::withSuffix(str_repeat('a', Slugger::MAX_LENGTH), 12);

        $this->assertSame(Slugger::MAX_LENGTH, strlen($slug));
        $this->assertStringEndsWith('-12', $slug);
        $this->assertSame('tricko-2', Slugger::withSuffix('tricko', 2));
    }
}
