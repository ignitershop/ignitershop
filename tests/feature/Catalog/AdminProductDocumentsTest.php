<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Media\Config\Media as MediaConfig;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Libraries\LocalFileStore;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Media\MediaFixtures;

/**
 * Product documents in the admin and on the product page.
 *
 * @internal
 */
final class AdminProductDocumentsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private MediaFixtures $fixtures;
    private MediaConfig $config;
    private MediaService $service;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new MediaFixtures();
        $this->config   = $this->fixtures->config();
        Factories::injectMock('config', MediaConfig::class, $this->config);
        $this->service = new MediaService($this->config);

        $taxClassId      = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId = (new ProductService())->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Linen tote bag']],
            ['sku' => 'LOPAR-DOC', 'price_gross' => 1900],
        );
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();
        Factories::reset('config');

        parent::tearDown();
    }

    public function testTheEditPageListsTheDocuments(): void
    {
        $public   = $this->upload('manual.pdf', true, 'Návod na použitie');
        $internal = $this->upload('internal.pdf', false);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId);

        $result->assertOK();
        $result->assertSee(lang('Catalog.documents.title'));
        $result->assertSee('x-data="productDocuments"');
        $result->assertSee('value="Návod na použitie"');
        $body = (string) $result->getBody();
        $this->assertStringContainsString('data-document-id="' . $public->id . '"', $body);
        $this->assertStringContainsString('data-document-id="' . $internal->id . '"', $body);
        // Previews go through the staff address, in the viewer
        $this->assertStringContainsString('href="' . $public->adminUrl() . '"', $body);
        $this->assertStringContainsString('data-lightbox-type="pdf"', $body);
        $this->assertStringContainsString('accept=".pdf,', $body);
    }

    public function testCustomerCannotChangeDocuments(): void
    {
        $media = $this->upload();
        $user  = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->postAs($user, 'admin/catalog/products/' . $this->productId . '/documents/' . $media->id . '/delete')->assertRedirect();
        $this->postAs($user, 'admin/catalog/products/' . $this->productId . '/documents/' . $media->id, ['title' => 'x', 'is_public' => '1'])->assertRedirect();

        $this->seeInDatabase('media', ['id' => $media->id, 'title' => null, 'is_public' => 0]);
    }

    public function testGuestCannotUpload(): void
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));
        Services::resetSingle('security');

        $result = $this->withSession([$tokenName => $hash])->post('admin/catalog/products/' . $this->productId . '/documents', [$tokenName => $hash]);

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAnUploadWithoutAFileIsRefused(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents');

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId) . '#documents');
        $result->assertSessionHas('errors', [lang('Catalog.documents.errors.missing')]);
        $result->assertSessionHas('tab', 'documents');
    }

    public function testAnUploadFromTheUploadAreaWithoutAFileIsRefused(): void
    {
        $result = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents');

        $result->assertStatus(422);
        $result->assertSee(lang('Catalog.documents.errors.missing'));
        $this->assertNotSame('', $result->response()->getHeaderLine('X-CSRF-TOKEN'));
    }

    public function testDocumentsOfAnUnknownProductAre404(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->postAs($this->admin(), 'admin/catalog/products/999999/documents');
    }

    public function testADocumentOfAnotherProductCannotBeTouched(): void
    {
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $otherId    = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Iný']], ['sku' => 'INY-DOC', 'price_gross' => 100]);
        $foreign    = $this->service->upload(ProductDocuments::SOURCE, $otherId, $this->fixtures->pdf());

        $this->expectException(PageNotFoundException::class);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents/' . $foreign->id . '/delete');
    }

    public function testTitleAndVisibilityAreSavedInPlace(): void
    {
        $media = $this->upload();

        $saved = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents/' . $media->id, [
            'title'     => '  Certifikát  CE ',
            'is_public' => '1',
        ]);

        $saved->assertOK();
        $saved->assertSee(lang('Catalog.documents.saved'));
        $this->seeInDatabase('media', ['id' => $media->id, 'title' => 'Certifikát CE', 'is_public' => 1]);

        // An unchecked switch sends nothing: internal again
        $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents/' . $media->id, ['title' => ''])->assertOK();
        $this->seeInDatabase('media', ['id' => $media->id, 'title' => null, 'is_public' => 0]);

        // The change is in the product's history
        $this->seeInDatabase('audit_logs', ['action' => 'product.updated', 'subject_type' => 'product', 'subject_id' => $this->productId]);
    }

    public function testDocumentsAreReorderedByDragging(): void
    {
        $first  = $this->upload('a.pdf');
        $second = $this->upload('b.pdf');
        $third  = $this->upload('c.pdf');

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents/order', [
            'order' => $third->id . ',' . $first->id . ',' . $second->id,
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.documents.ordered'));
        $this->seeInDatabase('media', ['id' => $third->id, 'position' => 0]);
        $this->seeInDatabase('media', ['id' => $first->id, 'position' => 1]);
        $this->seeInDatabase('media', ['id' => $second->id, 'position' => 2]);
    }

    public function testDeleteRemovesTheFile(): void
    {
        $media = $this->upload();
        $path  = (new LocalFileStore($this->config))->path($media->file_key);

        $deleted = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/documents/' . $media->id . '/delete');

        $deleted->assertOK();
        $this->assertStringContainsString('hx-swap-oob', (string) $deleted->response()->getBody());
        $this->dontSeeInDatabase('media', ['id' => $media->id]);
        $this->assertFileDoesNotExist($path);
    }

    public function testTheProductPageListsPublicDocumentsOnly(): void
    {
        $public = $this->upload('navod.pdf', true, 'Návod na použitie');
        $this->upload('interny.pdf', false, 'Interná kalkulácia');
        $video = $this->service->upload(ProductDocuments::SOURCE, $this->productId, $this->fixtures->mp4(), ['public' => true]);

        $slug   = (string) $this->grabFromDatabase('product_translations', 'slug', ['product_id' => $this->productId, 'locale' => Locales::default()]);
        $result = $this->get('p/' . $slug);

        $result->assertOK();
        $result->assertSee(lang('Shop.documents.title'));
        $result->assertSee('Návod na použitie');
        $result->assertDontSee('Interná kalkulácia');
        $body = (string) $result->getBody();
        $this->assertStringContainsString('href="' . $public->publicUrl() . '"', $body);
        $this->assertStringContainsString('href="' . $public->publicUrl(true) . '"', $body);
        $this->assertStringContainsString('data-lightbox="product-documents" data-lightbox-type="pdf"', $body);
        $this->assertStringContainsString('data-lightbox-type="video"', $body);
        $this->assertStringContainsString('/files/' . $video->public_id . '/clip.mp4', $body);
        $this->assertStringNotContainsString('admin/media', $body);
    }

    public function testAProductWithoutDocumentsHasNoSection(): void
    {
        $this->upload('interny.pdf', false);
        $slug = (string) $this->grabFromDatabase('product_translations', 'slug', ['product_id' => $this->productId, 'locale' => Locales::default()]);

        $this->get('p/' . $slug)->assertDontSee('data-product-documents');
    }

    private function upload(string $name = 'manual.pdf', bool $public = false, ?string $title = null): Media
    {
        return $this->service->upload(ProductDocuments::SOURCE, $this->productId, $this->fixtures->pdf($name), ['public' => $public, 'title' => $title]);
    }
}
