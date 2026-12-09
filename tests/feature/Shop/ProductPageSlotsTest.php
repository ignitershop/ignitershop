<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Core\Config\Slots;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\FakeProductExtension;
use Tests\Support\Shop\FakeProductSlots;

/**
 * The product page's slots (shop.product.details, .buy, .facts): other
 * domains and add-ons add their panels without the page naming them, and
 * a variant that needs personalisation falls back to a neutral note when
 * nothing offers a way to order it.
 *
 * @internal
 */
final class ProductPageSlotsTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        FakeProductExtension::reset();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        FakeProductExtension::reset();
        Factories::reset('config');
        Services::resetSingle('productExtensions');

        parent::tearDown();
    }

    public function testCellsGetTheProductAndTheExtensionsValues(): void
    {
        $this->onlyCells([
            ['slot' => 'shop.product.details', 'cell' => FakeProductSlots::class . '::details'],
            ['slot' => 'shop.product.buy', 'cell' => FakeProductSlots::class . '::buy'],
            ['slot' => 'shop.product.facts', 'cell' => FakeProductSlots::class . '::facts'],
        ]);
        $this->onlyFakeExtension();

        $productId                                = $this->product();
        $personalId                               = $this->products->addVariant($productId, ['sku' => 'MUG-TEXT', 'price_gross' => 1500, 'availability' => 'personalized', 'position' => 1]);
        FakeProductExtension::$mottos[$productId] = 'Carpe diem';

        $result = $this->get('p/hrncek');
        $result->assertOK();
        $body = (string) $result->response()->getBody();

        $this->assertStringContainsString('<div data-fake-details="' . $productId . '">Carpe diem</div>', $body);
        $this->assertStringContainsString('data-fake-buy href="#" data-variants="' . $personalId . '"', $body);
        $this->assertStringContainsString('<section data-fake-facts="some"></section>', $body);
        // The cell offers the way to order, so no fallback
        $this->assertStringNotContainsString('data-personalize-unavailable', $body);
        // The extension says the product can be personalised: those pieces cannot be returned
        $result->assertSee(lang('Shop.product.noReturnPersonalizable'));
        // Order: details above the buy box, facts below it
        $this->assertLessThan(strpos($body, 'class="buy-form'), strpos($body, 'data-fake-details'));
        $this->assertGreaterThan(strpos($body, 'data-product-facts'), strpos($body, 'data-fake-facts'));
    }

    public function testAPersonalisedVariantWithoutAWayToOrderItGetsANeutralNote(): void
    {
        $this->onlyCells([]);
        $this->onlyFakeExtension();

        $this->product('personalized');

        $result = $this->get('p/hrncek');
        $result->assertOK();
        $body = (string) $result->response()->getBody();

        // The cart button stays hidden (is-personalized) and the note explains why
        $this->assertStringContainsString('class="buy-form space-y-4 is-personalized"', $body);
        $this->assertStringContainsString('data-personalize-unavailable', $body);
        $result->assertSee(lang('Shop.product.personalizeUnavailable'));
        $result->assertSee(lang('Shop.product.personalizedNoWithdrawal'));
        // Nothing links to a request form the shop may not have
        $this->assertStringNotContainsString('data-personalize-link', $body);
    }

    public function testAProductWithoutPersonalisedVariantsHasNoPersonalisationBlock(): void
    {
        $this->onlyCells([['slot' => 'shop.product.buy', 'cell' => FakeProductSlots::class . '::buy']]);
        $this->onlyFakeExtension();
        $this->product();

        $body = (string) $this->get('p/hrncek')->response()->getBody();

        $this->assertStringNotContainsString('data-buy-personalize', $body);
        $this->assertStringNotContainsString('data-fake-buy', $body);
        $this->assertStringNotContainsString('data-no-withdrawal', $body);
    }

    /**
     * @param list<array{slot: string, cell: string, order?: int}> $cells
     */
    private function onlyCells(array $cells): void
    {
        $slots        = new Slots();
        $slots->cells = $cells;
        Factories::injectMock('config', Slots::class, $slots);
    }

    private function onlyFakeExtension(): void
    {
        $config                    = new Catalog();
        $config->productExtensions = [FakeProductExtension::class];
        Services::injectMock('productExtensions', new ProductExtensionRegistry($config));
    }

    private function product(string $availability = 'in_stock'): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Hrnček']],
            ['sku' => 'MUG', 'price_gross' => 1200, 'availability' => $availability],
        );
    }
}
