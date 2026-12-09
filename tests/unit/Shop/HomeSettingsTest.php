<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\Services\HomeSettings;

/**
 * @internal
 */
final class HomeSettingsTest extends CIUnitTestCase
{
    public function testParsePostsKeepsOnlySafeLines(): void
    {
        $posts = HomeSettings::parsePosts(implode("\r\n", [
            '/assets/ig/1.jpg | https://www.instagram.com/p/A/',
            'assets/ig/2.webp|https://www.instagram.com/p/B/',
            '../etc/passwd.jpg | https://www.instagram.com/p/C/',
            'assets/ig/3.jpg | javascript:alert(1)',
            'assets/ig/4.jpg | http://www.instagram.com/p/D/',
            'assets/ig/5.php | https://www.instagram.com/p/E/',
            'just text',
            '',
        ]));

        $this->assertSame([
            ['image' => 'assets/ig/1.jpg', 'url' => 'https://www.instagram.com/p/A/'],
            ['image' => 'assets/ig/2.webp', 'url' => 'https://www.instagram.com/p/B/'],
        ], $posts);
    }

    public function testNormalizeFoldsOneLineFieldsAndKeepsLines(): void
    {
        $settings = new HomeSettings(service('settings'));
        $values   = $settings->normalize([
            'heroTitle'  => "  Veci,\n ktoré   majú ",
            'bandItems'  => "Darčeky\r\nHračky ",
            'heroImage1' => '/assets/home/1.jpg',
            'unknown'    => 'ignored',
        ]);

        $this->assertSame('Veci, ktoré majú', $values['heroTitle']);
        $this->assertSame("Darčeky\nHračky", $values['bandItems']);
        $this->assertSame('assets/home/1.jpg', $values['heroImage1']);
        $this->assertArrayNotHasKey('unknown', $values);
        $this->assertSame('', $values['promo1Title']);
    }
}
