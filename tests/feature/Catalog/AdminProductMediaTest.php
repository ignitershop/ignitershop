<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;

/**
 * Product images, safety texts and the made-to-measure flag in the admin.
 *
 * @internal
 */
final class AdminProductMediaTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ImageFixtures $fixtures;
    private ProductImages $config;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new ImageFixtures();
        $this->config   = $this->fixtures->config();
        Factories::injectMock('config', ProductImages::class, $this->config);

        $taxClassId      = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId = (new ProductService())->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Linen tote bag']],
            ['sku' => 'TOTE-1', 'price_gross' => 1900],
        );
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();

        parent::tearDown();
    }

    public function testGuestCannotUpload(): void
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));
        Services::resetSingle('security');

        $result = $this->withSession([$tokenName => $hash])->post('admin/catalog/products/' . $this->productId . '/images', [$tokenName => $hash]);

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerCannotChangeImages(): void
    {
        $image = $this->upload();
        $user  = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->postAs($user, 'admin/catalog/products/' . $this->productId . '/images/' . $image . '/delete')->assertRedirect();
        $this->postAs($user, 'admin/catalog/products/' . $this->productId . '/images/update', ['images' => [$image => ['alt' => 'x']]])->assertRedirect();

        $this->seeInDatabase('product_images', ['id' => $image, 'alt' => null]);
    }

    public function testUploadWithoutFilesIsRefused(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images');

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId) . '#images');
        $result->assertSessionHas('errors', [lang('Catalog.images.errors.missing')]);
    }

    public function testUploadToUnknownProductIs404(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->postAs($this->admin(), 'admin/catalog/products/999999/images');
    }

    public function testEditPageAndListShowTheImages(): void
    {
        $this->upload('Linen tote from the side');

        $admin = $this->admin();
        $edit  = $this->actingAs($admin)->get('admin/catalog/products/' . $this->productId);

        $edit->assertOK();
        $edit->assertSee(lang('Catalog.images.title'));
        $edit->assertSee('enctype="multipart/form-data"');
        $edit->assertSee('value="Linen tote from the side"');
        $this->assertMatchesRegularExpression('#src="[^"]*/media/products/[0-9a-f]{2}/[0-9a-f]{32}-320\.jpg"#', (string) $edit->getBody());

        $list = $this->actingAs($admin)->get('admin/catalog/products');
        $this->assertMatchesRegularExpression('#<img src="[^"]*/media/products/[0-9a-f]{2}/[0-9a-f]{32}-320\.jpg"[^>]*class="avatar#', (string) $list->getBody());
    }

    public function testAdminUpdatesAndDeletesImages(): void
    {
        $first  = $this->upload();
        $second = $this->upload();
        $admin  = $this->admin();

        $this->postAs($admin, 'admin/catalog/products/' . $this->productId . '/images/update', [
            'images' => [
                $first  => ['alt' => 'Zboku', 'variant_id' => '', 'position' => '3'],
                $second => ['alt' => 'Spredu', 'variant_id' => '', 'position' => '0'],
            ],
        ])->assertSessionHas('message', lang('Catalog.images.updated'));

        $this->seeInDatabase('product_images', ['id' => $first, 'alt' => 'Zboku', 'position' => 1]);
        $this->seeInDatabase('product_images', ['id' => $second, 'alt' => 'Spredu', 'position' => 0]);

        $this->postAs($admin, 'admin/catalog/products/' . $this->productId . '/images/' . $first . '/delete')
            ->assertSessionHas('message', lang('Catalog.images.deleted'));

        $this->dontSeeInDatabase('product_images', ['id' => $first]);
    }

    public function testImageCannotBeMovedToAnotherProductsVariant(): void
    {
        $image      = $this->upload();
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $otherId    = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Iný']], ['sku' => 'INY-1', 'price_gross' => 100]);
        $foreign    = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $otherId]);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images/update', [
            'images' => [$image => ['alt' => '', 'variant_id' => (string) $foreign, 'position' => '0']],
        ])->assertSessionHas('errors', [lang('Catalog.images.errors.variant')]);

        $this->seeInDatabase('product_images', ['id' => $image, 'variant_id' => null]);
    }

    public function testImageOfAnotherProductCannotBeDeletedThroughThisOne(): void
    {
        $image      = $this->upload();
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $otherId    = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Iný']], ['sku' => 'INY-1', 'price_gross' => 100]);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $otherId . '/images/' . $image . '/delete')
            ->assertSessionHas('errors', [lang('Catalog.images.notFound')]);

        $this->seeInDatabase('product_images', ['id' => $image]);
    }

    public function testTheGridIsDraggedIntoOrderAndTheFirstIsMain(): void
    {
        $first  = $this->upload();
        $second = $this->upload();
        $third  = $this->upload();

        $page = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId)->response()->getBody();
        $this->assertStringContainsString('x-data="productImages"', $page);
        $this->assertMatchesRegularExpression('#data-image-id="' . $first . '".*data-image-id="' . $second . '".*data-image-id="' . $third . '"#s', $page);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images/order', [
            'order' => $third . ',' . $first . ',' . $second,
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.images.ordered'));
        $this->seeInDatabase('product_images', ['id' => $third, 'position' => 0]);
        $this->seeInDatabase('product_images', ['id' => $first, 'position' => 1]);
        $this->seeInDatabase('product_images', ['id' => $second, 'position' => 2]);
    }

    public function testOneImageIsSavedAsItChangesAndDeletedInPlace(): void
    {
        $image = $this->upload();

        $saved = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images/' . $image, [
            'alt'        => '  Linen tote from the side ',
            'variant_id' => '',
        ]);
        $saved->assertOK();
        $saved->assertSee(lang('Catalog.images.saved'));
        $this->seeInDatabase('product_images', ['id' => $image, 'alt' => 'Linen tote from the side', 'variant_id' => null]);

        // htmx swaps the card for nothing: only the toast and the new CSRF token are left
        $deleted = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images/' . $image . '/delete');
        $deleted->assertOK();
        $this->assertStringContainsString('hx-swap-oob', (string) $deleted->response()->getBody());
        $this->dontSeeInDatabase('product_images', ['id' => $image]);
    }

    public function testAnUploadFromTheUploadAreaWithoutAFileIsRefused(): void
    {
        $result = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/images');

        $result->assertStatus(422);
        $this->assertNotSame('', $result->response()->getHeaderLine('X-CSRF-TOKEN'));
    }

    public function testAdminSavesSafetyTextsAndMadeToMeasure(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId, [
            'status'             => 'active',
            'tax_class_id'       => (string) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']),
            'is_made_to_measure' => '1',
            'translations'       => [
                Locales::default() => [
                    'name'              => 'Linen tote bag',
                    'safety_info'       => 'Nevhodné pre deti do 3 rokov.',
                    'care_instructions' => 'Umývajte ručne, občas natrite olejom.',
                ],
                Locales::second() => ['name' => '', 'safety_info' => '', 'care_instructions' => ''],
            ],
        ]);

        $result->assertRedirect();
        $this->seeInDatabase('products', ['id' => $this->productId, 'is_made_to_measure' => 1]);
        $this->seeInDatabase('product_translations', [
            'product_id'        => $this->productId,
            'locale'            => Locales::default(),
            'safety_info'       => 'Nevhodné pre deti do 3 rokov.',
            'care_instructions' => 'Umývajte ručne, občas natrite olejom.',
        ]);

        $edit = $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId);
        $edit->assertSee('Nevhodné pre deti do 3 rokov.');
        $this->assertMatchesRegularExpression('/name="is_made_to_measure" value="1" checked/', (string) $edit->getBody());

        $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId, [
            'status'             => 'active',
            'tax_class_id'       => (string) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']),
            'is_made_to_measure' => '0',
            'translations'       => [Locales::default() => ['name' => 'Linen tote bag']],
        ])->assertRedirect();

        $this->seeInDatabase('products', ['id' => $this->productId, 'is_made_to_measure' => 0]);
    }

    private function upload(?string $alt = null): int
    {
        return (int) (new ProductImageService($this->config))->upload($this->productId, $this->fixtures->jpeg(400, 300, bin2hex(random_bytes(4)) . '.jpg'), null, $alt)->id;
    }
}
