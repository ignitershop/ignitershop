<?php

declare(strict_types=1);

namespace Tests\Feature\App;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Consent\Cells\Consent;
use IgniterShop\Core\Bundles\ShopScriptsBundle;
use IgniterShop\Core\Config\ShopLayout;
use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Drivers\ManualCarrier;
use IgniterShop\Shipping\Libraries\PickupPointAssets;
use IgniterShop\Testing\DatabaseTestCase;
use Tatter\Assets\Asset;
use Tests\Support\Core\FakeLayoutExtension;

/**
 * Domains add view cells and scripts to the shop layout through
 * ShopLayout; the layout and its bundle name none of them.
 *
 * @internal
 */
final class ShopLayoutExtensionsTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testConsentAndShippingRegisterTheirParts(): void
    {
        $config = config(ShopLayout::class);

        $this->assertSame([Consent::class . '::head'], OrderedList::names($config->headCells, 'cell'));
        $this->assertSame([Consent::class . '::body'], OrderedList::names($config->bodyCells, 'cell'));
        // An installation's packages may add their own providers
        $this->assertContains(PickupPointAssets::class, OrderedList::classes($config->scriptProviders));
    }

    public function testProvidedScriptsFollowThePlatformsOwnAndBadPathsAreLeftOut(): void
    {
        // Only the platform's own carrier, whose picker brings no script
        $shipping           = new ShippingConfig();
        $shipping->carriers = ['manual' => ManualCarrier::class];
        Factories::injectMock('config', ShippingConfig::class, $shipping);

        $this->injectLayout(static function (ShopLayout $config): void {
            $config->scriptProviders[] = ['class' => FakeLayoutExtension::class, 'order' => 20];
        });

        $scripts = array_map(static fn (Asset $asset): string => (string) preg_replace('~^.*/assets/(js/[a-z-]+\.js).*$~s', '$1', (string) $asset), (new ShopScriptsBundle())->getAssets());

        // Consent Mode defaults first, then the platform's components, then
        // the domains' scripts by provider order
        $this->assertSame('js/consent.js', $scripts[0]);
        $this->assertSame(['js/product-tiers.js', 'js/htmx-boost.js'], array_values(array_intersect($scripts, ['js/product-tiers.js', 'js/htmx-boost.js'])));
        $this->assertNotContains('js/missing-fake-extension.js', $scripts);
        $this->assertCount(0, array_filter($scripts, static fn (string $script): bool => str_contains($script, 'outside')));
    }

    public function testCellsAreRenderedInTheHeadAndAtTheEndOfTheBodyByOrder(): void
    {
        $this->injectLayout(static function (ShopLayout $config): void {
            $config->headCells[] = ['cell' => FakeLayoutExtension::class . '::head', 'order' => 20];
            $config->bodyCells[] = ['cell' => FakeLayoutExtension::class . '::body', 'order' => 5];
        });

        $body = (string) $this->get('/')->response()->getBody();
        $head = substr($body, 0, (int) strpos($body, '</head>'));

        $this->assertStringContainsString('<meta name="fake-extension" content="head">', $head);
        $this->assertLessThan(strpos($head, '/assets/css/shop.css'), strpos($head, 'fake-extension'));

        // Before the consent state (order 10), after the footer
        $marker = (int) strpos($body, 'data-fake-extension');
        $this->assertGreaterThan(strpos($body, '</footer>'), $marker);
        $this->assertLessThan(strpos($body, 'id="consent-state"'), $marker);
    }

    /**
     * @param callable(ShopLayout): void $change
     */
    private function injectLayout(callable $change): void
    {
        $config = new ShopLayout();
        $change($config);
        Factories::injectMock('config', ShopLayout::class, $config);
    }
}
