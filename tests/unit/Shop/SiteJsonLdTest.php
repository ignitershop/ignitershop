<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\ViewModels\SiteJsonLd;

/**
 * @internal
 */
final class SiteJsonLdTest extends CIUnitTestCase
{
    public function testNamesCannotBreakOutOfTheScriptElement(): void
    {
        $evil   = 'Shop </script><script>alert(1)</script>';
        $blocks = SiteJsonLd::blocks($evil, 'https://shop.test/', ['companyName' => $evil, 'street' => '</script>'], [], 'https://shop.test/search');

        $this->assertCount(2, $blocks);

        foreach ($blocks as $block) {
            $this->assertStringNotContainsString('</script>', $block);
            $this->assertStringNotContainsString('<script', $block);
        }

        $this->assertSame($evil, json_decode($blocks[0], true)['name']);
        $this->assertSame($evil, json_decode($blocks[1], true)['name']);
    }

    public function testNothingIsSentForAShopWithoutAName(): void
    {
        $this->assertSame([], SiteJsonLd::blocks('  ', 'https://shop.test/', [], [], 'https://shop.test/search'));
    }

    public function testOnlyHttpsProfilesAreKept(): void
    {
        $data = SiteJsonLd::organization('Shop', 'https://shop.test/', [], [
            'https://www.instagram.com/shop',
            'http://insecure.test/shop',
            'javascript:alert(1)',
            'https://not a url',
        ]);

        $this->assertSame(['https://www.instagram.com/shop'], $data['sameAs']);
    }
}
