<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Fast product management in the admin list: quick edit, bulk status and
 * price, duplicating, CSV export and import.
 *
 * @internal
 */
final class AdminProductToolsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $taxClassId;
    private ProductCsv $csvConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxClassId            = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->csvConfig             = new ProductCsv();
        $this->csvConfig->uploadPath = WRITEPATH . 'tests-csv/' . bin2hex(random_bytes(6)) . '/';
        Factories::injectMock('config', ProductCsv::class, $this->csvConfig);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        foreach (glob($this->csvConfig->uploadPath . '*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->csvConfig->uploadPath)) {
            rmdir($this->csvConfig->uploadPath);
        }

        Factories::reset('config');

        parent::tearDown();
    }

    #[DataProvider('provideCustomerIsDenied')]
    public function testCustomerIsDenied(string $method, string $uri): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);
        $customer  = $this->userInGroup('customer');
        $uri       = str_replace('{id}', (string) $productId, $uri);

        $result = $method === 'get'
            ? $this->actingAs($customer)->get($uri)
            : $this->postAs($customer, $uri, ['product_ids' => [(string) $productId], 'bulk_status' => 'archived', 'field' => 'price', 'value' => '1']);

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'draft', 'deleted_at' => null]);
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2490]);
        $this->seeNumRecords(1, 'products', []);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCustomerIsDenied(): iterable
    {
        yield 'row' => ['get', 'admin/catalog/products/{id}/row?edit=price'];

        yield 'quick edit' => ['post', 'admin/catalog/products/{id}/quick'];

        yield 'bulk status' => ['post', 'admin/catalog/products/bulk-status'];

        yield 'bulk price' => ['post', 'admin/catalog/products/bulk-price'];

        yield 'duplicate' => ['post', 'admin/catalog/products/{id}/duplicate'];

        yield 'export' => ['get', 'admin/catalog/products/export'];

        yield 'import form' => ['get', 'admin/catalog/products/import'];

        yield 'import preview' => ['post', 'admin/catalog/products/import'];

        yield 'import apply' => ['post', 'admin/catalog/products/import/apply'];
    }

    public function testTheListOffersQuickEditOnlyForASingleVariant(): void
    {
        $single = $this->createProduct('Tričko', 'TEE', 2490);
        $multi  = $this->createProduct('Mikina', 'HOODIE', 4990);
        (new ProductService())->addVariant($multi, ['sku' => 'HOODIE-XL', 'price_gross' => 5490]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products');

        $result->assertOK();
        $body = html_entity_decode((string) $result->response()->getBody());
        $this->assertStringContainsString('/products/' . $single . '/row?edit=price"', $body);
        $this->assertStringContainsString('/products/' . $single . '/row?edit=stock"', $body);
        $this->assertStringNotContainsString('/products/' . $multi . '/row?edit=price"', $body);
        $this->assertStringContainsString('/products/' . $multi . '#variants"', $body);
        // Status works for any product
        $this->assertStringContainsString('/products/' . $multi . '/row?edit=status"', $body);
    }

    public function testTheRowOpensAQuickEditForm(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/catalog/products/' . $productId . '/row?edit=price');

        $result->assertOK();
        // A bare <tr> is not parsed as a document, so the markup is matched as text
        $body = (string) $result->response()->getBody();
        $this->assertMatchesRegularExpression('/<form [^>]*x-data="quickEdit"/', $body);
        $this->assertStringContainsString('<input type="text" name="value" value="24,90"', $body);
        $this->assertStringContainsString('name="field" value="price"', $body);
        $result->assertDontSee(lang('App.admin.logout'));
    }

    public function testQuickEditSavesThePriceThroughThePriceHistory(): void
    {
        Time::setTestNow('2026-05-01 09:00:00');
        $productId = $this->createProduct('Tričko', 'TEE', 2490);

        Time::setTestNow('2026-05-02 09:00:00');
        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $productId . '/quick', [
            'field' => 'price',
            'value' => '19,90',
        ]);

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('id="product-row-' . $productId . '"', $body);
        $this->assertStringContainsString(format_money(1990), $body);
        $this->assertStringContainsString(lang('Catalog.admin.productTools.quickSaved'), $body);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'price_gross' => 1990]);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 1990, 'valid_from' => '2026-05-02 09:00:00']);
    }

    public function testQuickEditRefusesAnInvalidValueAndKeepsTheFormOpen(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/' . $productId . '/quick', [
            'field' => 'price',
            'value' => '19,999',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.validation.money'));
        $this->assertMatchesRegularExpression('/name="value" value="19,999" class="[^"]*is-invalid/', (string) $result->response()->getBody());
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2490]);
    }

    public function testQuickEditOfStockAndStatus(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);
        $admin     = $this->admin();

        $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/catalog/products/' . $productId . '/quick', ['field' => 'stock', 'value' => '-2'])->assertOK();
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'stock_on_hand' => -2]);

        $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/catalog/products/' . $productId . '/quick', ['field' => 'status', 'value' => 'archived'])->assertOK();
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'archived']);
        $this->dontSeeInDatabase('products', ['id' => $productId, 'deleted_at' => null]);

        $refused = $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/catalog/products/' . $productId . '/quick', ['field' => 'status', 'value' => 'sold']);
        $this->assertStringContainsString('<select name="value" class="form-select is-invalid"', (string) $refused->response()->getBody());
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'archived']);
    }

    public function testQuickEditRefusesPriceOfSeveralVariantsAndUntrackedStock(): void
    {
        $multi = $this->createProduct('Mikina', 'HOODIE', 4990);
        (new ProductService())->addVariant($multi, ['sku' => 'HOODIE-XL', 'price_gross' => 5490]);
        $untracked = (new ProductService())->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Šál']], ['sku' => 'SCARF', 'price_gross' => 1500, 'track_stock' => 0]);
        $admin     = $this->admin();

        $price = $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/catalog/products/' . $multi . '/quick', ['field' => 'price', 'value' => '10']);
        $price->assertSee(lang('Catalog.admin.productTools.quickNotEditable'));
        $this->seeInDatabase('product_variants', ['sku' => 'HOODIE', 'price_gross' => 4990]);

        $stock = $this->withHeaders([])->postAs($admin, 'admin/catalog/products/' . $untracked . '/quick', ['field' => 'stock', 'value' => '5']);
        $stock->assertRedirectTo(url_to('admin-catalog-products'));
        $stock->assertSessionHas('error', lang('Catalog.admin.productTools.quickNotEditable'));
        $this->seeInDatabase('product_variants', ['sku' => 'SCARF', 'stock_on_hand' => 0]);
    }

    public function testBulkStatusArchivesAndReportsCounts(): void
    {
        $tee   = $this->createProduct('Tričko', 'TEE', 2490);
        $mug   = $this->createProduct('Hrnček', 'MUG', 999);
        $scarf = $this->createProduct('Šál', 'SCARF', 1500);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/bulk-status', [
            'product_ids' => [(string) $tee, (string) $mug],
            'bulk_status' => 'archived',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.productTools.bulkStatusChanged', [2, 0]));
        // The refreshed list no longer shows archived products
        $result->assertSee('Šál');
        $result->assertDontSee('Hrnček');
        $this->seeInDatabase('products', ['id' => $tee, 'status' => 'archived']);
        $this->dontSeeInDatabase('products', ['id' => $mug, 'deleted_at' => null]);
        $this->seeInDatabase('products', ['id' => $scarf, 'status' => 'draft', 'deleted_at' => null]);

        $again = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/bulk-status', [
            'product_ids' => [(string) $tee, (string) $scarf],
            'bulk_status' => 'draft',
        ]);
        $again->assertSee(lang('Catalog.admin.productTools.bulkStatusChanged', [1, 1]));
        $this->seeInDatabase('products', ['id' => $tee, 'status' => 'draft', 'deleted_at' => null]);
    }

    public function testBulkStatusNeedsProductsAndAStatus(): void
    {
        $tee = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/bulk-status', ['product_ids' => [(string) $tee], 'bulk_status' => 'sold']);

        $result->assertRedirectTo(url_to('admin-catalog-products'));
        $result->assertSessionHas('error', lang('Catalog.admin.productTools.bulkStatusInvalid'));
    }

    public function testBulkPriceChangesEveryVariant(): void
    {
        $hoodie = $this->createProduct('Mikina', 'HOODIE', 4990);
        (new ProductService())->addVariant($hoodie, ['sku' => 'HOODIE-XL', 'price_gross' => 5495]);
        $tee = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/bulk-price', [
            'product_ids'     => [(string) $hoodie],
            'price_direction' => 'increase',
            'price_unit'      => 'percent',
            'price_value'     => '10',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.productTools.bulkPriceChanged', [2, 0]));
        $this->seeInDatabase('product_variants', ['sku' => 'HOODIE', 'price_gross' => 5489]);
        $this->seeInDatabase('product_variants', ['sku' => 'HOODIE-XL', 'price_gross' => 6045]);
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2490]);
        $this->seeInDatabase('price_history', ['variant_id' => (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'HOODIE-XL']), 'price_gross' => 6045]);
        $this->assertGreaterThan(0, $tee);
    }

    public function testBulkPriceRefusesInvalidInput(): void
    {
        $tee = $this->createProduct('Tričko', 'TEE', 2490);

        foreach ([['decrease', 'percent', '100'], ['increase', 'amount', '-1'], ['increase', 'amount', '0']] as [$direction, $unit, $value]) {
            $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/bulk-price', [
                'product_ids'     => [(string) $tee],
                'price_direction' => $direction,
                'price_unit'      => $unit,
                'price_value'     => $value,
            ]);

            $result->assertSee(lang('Catalog.admin.productTools.bulkPriceInvalid', [1000]));
        }

        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2490]);
    }

    public function testDuplicateOpensTheCopy(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId . '/duplicate');

        $copyId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['sku' => 'TEE-COPY']);
        $this->assertNotSame($productId, $copyId);
        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $copyId));
        $result->assertSessionHas('message', lang('Catalog.admin.productTools.duplicated'));
        $this->seeInDatabase('product_translations', ['product_id' => $copyId, 'name' => lang('Catalog.admin.productTools.copyName', ['Tričko'])]);
    }

    public function testTheEditPageOffersDuplicate(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId);

        $result->assertSee('action="' . url_to('admin-catalog-product-duplicate', $productId) . '"');
    }

    public function testExportFollowsTheFilters(): void
    {
        $this->createProduct('Tričko', 'TEE', 2490);
        $this->createProduct('Hrnček', 'MUG', 999);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/export?q=TEE');

        $response = $result->response();
        $this->assertInstanceOf(DownloadResponse::class, $response);
        $response->buildHeaders();
        $this->assertStringContainsString('text/csv', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment; filename="products-', $response->getHeaderLine('Content-Disposition'));

        ob_start();
        $response->sendBody();
        $csv = (string) ob_get_clean();

        $this->assertStringStartsWith("\u{FEFF}sku;name;status;price;stock;gtin;categories\n", $csv);
        $this->assertStringContainsString("TEE;Tričko;draft;24,90;3;;\n", $csv);
        $this->assertStringNotContainsString('MUG', $csv);
    }

    public function testTheImportFormRenders(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/products/import');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.csv.title'));
        $result->assertSeeElement('input[name=csv_file]');
    }

    public function testThePreviewNeedsAFile(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products/import');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $result->assertSee('class="form-control is-invalid"');
    }

    public function testApplyUpdatesFromTheUploadedFile(): void
    {
        $productId = $this->createProduct('Tričko', 'TEE', 2490);
        $token     = bin2hex(random_bytes(16));
        mkdir($this->csvConfig->uploadPath, 0700, true);
        file_put_contents($this->csvConfig->uploadPath . $token . '.csv', "sku;price;stock;status\nTEE;19,90;8;active\nNOPE;1;;\n");

        $result = $this->postWithSession($this->admin(), 'admin/catalog/products/import/apply', ['catalogCsvImport' => $token], ['token' => $token]);

        $result->assertRedirectTo(url_to('admin-catalog-products'));
        $result->assertSessionHas('message', lang('Catalog.admin.csv.applied', [1, 1, 1]));
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 1990, 'stock_on_hand' => 8]);
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'active']);
        // The file is used once
        $this->assertFileDoesNotExist($this->csvConfig->uploadPath . $token . '.csv');
    }

    public function testApplyNeedsTheTokenOfThisSession(): void
    {
        $this->createProduct('Tričko', 'TEE', 2490);
        $token = bin2hex(random_bytes(16));
        mkdir($this->csvConfig->uploadPath, 0700, true);
        file_put_contents($this->csvConfig->uploadPath . $token . '.csv', "sku;price\nTEE;1\n");

        $result = $this->postWithSession($this->admin(), 'admin/catalog/products/import/apply', ['catalogCsvImport' => bin2hex(random_bytes(16))], ['token' => $token]);

        $result->assertRedirectTo(url_to('admin-catalog-products-import'));
        $result->assertSessionHas('error', lang('Catalog.admin.csv.expired'));
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2490]);
        $this->assertFileExists($this->csvConfig->uploadPath . $token . '.csv');
    }

    /**
     * postAs() with more values in the session.
     *
     * @param array<string, mixed> $session
     * @param array<string, mixed> $data
     */
    private function postWithSession(User $user, string $uri, array $session, array $data): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');

        return $this->actingAs($user)
            ->withSession([...$session, $tokenName => $hash])
            ->post($uri, [...$data, $tokenName => $hash]);
    }

    private function createProduct(string $name, string $sku, int $priceGross): int
    {
        return (new ProductService())->create(
            ['tax_class_id' => $this->taxClassId],
            [Locales::default() => ['name' => $name]],
            ['sku' => $sku, 'price_gross' => $priceGross, 'stock_on_hand' => 3],
        );
    }
}
