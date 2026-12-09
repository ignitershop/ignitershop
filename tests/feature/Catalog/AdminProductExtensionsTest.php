<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Config\Services;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\FakeProductExtension;

/**
 * A product extension's fields in the admin product form: rendered in the
 * "Advanced" block, validated with the form and saved with the product.
 *
 * @internal
 */
final class AdminProductExtensionsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $taxClassId;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        FakeProductExtension::reset();

        $config                    = new Catalog();
        $config->productExtensions = [FakeProductExtension::class];
        Services::injectMock('productExtensions', new ProductExtensionRegistry($config));

        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId  = (new ProductService())->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Hrnček']],
            ['sku' => 'MUG', 'price_gross' => 1200],
        );
    }

    protected function tearDown(): void
    {
        FakeProductExtension::reset();
        Services::resetSingle('productExtensions');

        parent::tearDown();
    }

    public function testTheFieldsRoundTripThroughTheForm(): void
    {
        FakeProductExtension::$mottos[$this->productId] = 'Carpe';

        $edit = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId)->getBody();

        // In the collapsed "Advanced" block, with the stored value
        $this->assertMatchesRegularExpression('#<details class="form-advanced">.*<input name="fake_motto" value="Carpe" data-fake-extension>.*</details>#s', $edit);
        // Only the registered extensions take part
        $this->assertStringNotContainsString('data-product-extension=', $edit);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId, [
            'status'       => 'active',
            'tax_class_id' => (string) $this->taxClassId,
            'fake_motto'   => 'Memento',
            'translations' => [Locales::default() => ['name' => 'Hrnček']],
        ])->assertRedirect();

        $this->assertSame('Memento', FakeProductExtension::$mottos[$this->productId]);
        $this->assertSame(['fake_motto' => 'Memento'], FakeProductExtension::$saved);
    }

    public function testAnInvalidFieldOpensTheAdvancedBlockAndSavesNothing(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId, [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'fake_motto'   => 'Far too long for it',
            'translations' => [Locales::default() => ['name' => 'Hrnček']],
        ]);

        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('<details class="form-advanced" open>', $body);
        $this->assertStringContainsString('data-fake-error', $body);
        $this->assertStringContainsString('value="' . esc('Far too long for it', 'attr') . '"', $body);
        $this->assertNull(FakeProductExtension::$saved);
        $this->seeInDatabase('products', ['id' => $this->productId, 'status' => 'active']);
    }
}
