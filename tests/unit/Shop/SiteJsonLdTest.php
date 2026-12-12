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

    public function testLogoAndReturnPolicy(): void
    {
        $data = SiteJsonLd::organization('Shop', 'https://shop.test/', ['countryCode' => 'sk'], [], 'https://shop.test/img/mail.png', 30, 'SK');

        $this->assertSame('https://shop.test/img/mail.png', $data['logo']);
        $this->assertSame(30, $data['hasMerchantReturnPolicy']['merchantReturnDays']);
        $this->assertSame('SK', $data['hasMerchantReturnPolicy']['applicableCountry']);
        $this->assertSame('https://schema.org/MerchantReturnFiniteReturnWindow', $data['hasMerchantReturnPolicy']['returnPolicyCategory']);
    }

    public function testNoLogoOrPolicyWhenNotGiven(): void
    {
        $data = SiteJsonLd::organization('Shop', 'https://shop.test/', [], [], 'javascript:alert(1)', 0);

        $this->assertArrayNotHasKey('logo', $data);
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $data);
    }

    public function testNoPolicyWithoutASellerCountry(): void
    {
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', SiteJsonLd::organization('Shop', 'https://shop.test/', ['countryCode' => 'SK'], [], '', 14, ''));
    }

    public function testALogoCannotBreakOutOfTheScriptElement(): void
    {
        // Not an http(s) address without whitespace or markup: dropped
        $this->assertArrayNotHasKey('logo', SiteJsonLd::organization('Shop', 'https://shop.test/', [], [], 'https://x.test/a"></script>.png'));

        $blocks = SiteJsonLd::blocks('Shop', 'https://shop.test/', [], [], 'https://shop.test/search', 'https://shop.test/a.png?x=1&y=2', 14);

        $this->assertStringNotContainsString('&y', $blocks[0]);
        $this->assertSame('https://shop.test/a.png?x=1&y=2', json_decode($blocks[0], true)['logo']);
    }
}
