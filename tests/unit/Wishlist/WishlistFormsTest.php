<?php

declare(strict_types=1);

namespace Tests\Unit\Wishlist;

use CodeIgniter\Settings\Settings;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Discounts\Services\DiscountAdmin;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Libraries\WishlistCookie;
use IgniterShop\Wishlist\Libraries\WishlistOfferMailer;
use IgniterShop\Wishlist\Services\WishlistOffers;
use IgniterShop\Wishlist\Services\WishlistSettings;

/**
 * @internal
 */
final class WishlistFormsTest extends CIUnitTestCase
{
    public function testSettingsTakeAnUntickedSwitchAsOff(): void
    {
        $settings = new WishlistSettings($this->createStub(Settings::class));

        $this->assertSame(['guestsEnabled' => false, 'maxItems' => '50'], $settings->normalize(['maxItems' => ' 50 ']));
        $this->assertSame(['guestsEnabled' => true, 'maxItems' => ''], $settings->normalize(['guestsEnabled' => '1', 'maxItems' => ['x']]));
    }

    public function testOfferInputIsTrimmedAndTheCodeUpperCased(): void
    {
        $offers = new WishlistOffers($this->createStub(DiscountAdmin::class), $this->createStub(WishlistOfferMailer::class), new WishlistConfig());
        $input  = $offers->normalize(['type' => ' percentage ', 'percent' => '15', 'code' => ' fav-spring ', 'send' => ['1']]);

        $this->assertSame('percentage', $input['type']);
        $this->assertSame('FAV-SPRING', $input['code']);
        // Not a scalar, not posted: empty
        $this->assertSame('', $input['send']);
        $this->assertSame('', $input['ends_at']);
        $this->assertSame(WishlistOffers::FIELDS, array_keys($input));
    }

    public function testOfferDefaultsAreAPercentageForTwoWeeksToEveryoneWithConsent(): void
    {
        $offers   = new WishlistOffers($this->createStub(DiscountAdmin::class), $this->createStub(WishlistOfferMailer::class), new WishlistConfig());
        $defaults = $offers->defaults();

        $this->assertSame('percentage', $defaults['type']);
        $this->assertSame('1', $defaults['send']);
        $this->assertSame('1', $defaults['usage_limit_per_customer']);
        $this->assertGreaterThan($defaults['starts_at'], $defaults['ends_at']);
    }

    public function testTheCookieAcceptsOnlyAUlid(): void
    {
        $this->assertSame(1, preg_match(WishlistCookie::PATTERN, '01M89VE6NTT9V70SH4BY8ZXJNG'));
        $this->assertSame(0, preg_match(WishlistCookie::PATTERN, '01m89ve6ntt9v70sh4by8zxjng'));
        $this->assertSame(0, preg_match(WishlistCookie::PATTERN, "01M89VE6NTT9V70SH4BY8ZXJNG'--"));
    }
}
