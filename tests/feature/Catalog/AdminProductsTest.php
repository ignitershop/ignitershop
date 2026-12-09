<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class AdminProductsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/catalog/products');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/products');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testAdminWithoutCatalogPermissionIsDenied(): void
    {
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $result = $this->actingAs($user)->get('admin/catalog/products');

        $result->assertRedirect();
    }

    public function testAdminSeesTheList(): void
    {
        $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.products.title'));
        $result->assertSee('Tričko Lúka');
        $result->assertSee('TRICKO-1');
    }

    public function testSearchByNameOrSku(): void
    {
        $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        $this->createProduct('Mikina Lúka', 'MIKINA-1', 4990);

        $admin = $this->admin();

        $bySku = $this->actingAs($admin)->get('admin/catalog/products?q=MIKINA');
        $bySku->assertSee('Mikina Lúka');
        $bySku->assertDontSee('Tričko Lúka');

        $byName = $this->actingAs($admin)->get('admin/catalog/products?q=Tričko');
        $byName->assertSee('Tričko Lúka');
        $byName->assertDontSee('Mikina Lúka');
    }

    public function testHtmxSearchReturnsOnlyTheTable(): void
    {
        $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $result = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/catalog/products?q=TRICKO');

        $result->assertOK();
        $result->assertSee('Tričko Lúka');
        $result->assertDontSee(lang('App.admin.logout'));
    }

    public function testStatusFilterAndArchivedProducts(): void
    {
        $draftId    = $this->createProduct('Hrnček', 'DRAFT-1', 100);
        $archivedId = $this->createProduct('Šál', 'OLD-1', 100);

        $admin = $this->admin();
        $this->postAs($admin, 'admin/catalog/products/' . $archivedId . '/archive')->assertRedirect();

        $this->seeInDatabase('products', ['id' => $archivedId, 'status' => 'archived']);
        $this->dontSeeInDatabase('products', ['id' => $archivedId, 'deleted_at' => null]);

        $all = $this->actingAs($admin)->get('admin/catalog/products');
        $all->assertSee('Hrnček');
        $all->assertDontSee('Šál');

        $archived = $this->actingAs($admin)->get('admin/catalog/products?status=archived');
        $archived->assertSee('Šál');
        $archived->assertDontSee('Hrnček');

        $this->postAs($admin, 'admin/catalog/products/' . $archivedId . '/restore')->assertRedirect();
        $this->seeInDatabase('products', ['id' => $archivedId, 'status' => 'draft', 'deleted_at' => null]);
        $this->seeInDatabase('products', ['id' => $draftId, 'status' => 'draft']);
    }

    public function testCreateFormRenders(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/products/new');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.products.new'));
        $result->assertSeeElement('input[name=csrf_test_name]');
    }

    public function testAdminCreatesAProduct(): void
    {
        Time::setTestNow('2026-05-01 09:00:00');

        $result = $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'active',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [
                Locales::default() => ['name' => 'Tričko Lúka', 'slug' => ''],
                Locales::second()  => ['name' => 'Lúka T-shirt', 'slug' => ''],
            ],
            'variant' => ['sku' => 'TRICKO-1', 'price' => '24,90', 'stock_on_hand' => '7'],
        ]);

        $productId = (int) $this->grabFromDatabase('product_translations', 'product_id', ['slug' => 'tricko-luka']);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $productId));
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'active', 'tax_class_id' => $this->taxClassId]);
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second(), 'slug' => 'luka-t-shirt']);
        $this->seeInDatabase('product_variants', ['product_id' => $productId, 'sku' => 'TRICKO-1', 'price_gross' => 2490, 'stock_on_hand' => 7, 'is_default' => 1]);

        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 2490, 'valid_from' => '2026-05-01 09:00:00']);
    }

    public function testEnglishIsOptionalOnCreate(): void
    {
        $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Šál'], Locales::second() => ['name' => '']],
            'variant'      => ['sku' => 'SAL-1', 'price' => '12', 'stock_on_hand' => ''],
        ])->assertRedirect();

        $productId = (int) $this->grabFromDatabase('product_translations', 'product_id', ['slug' => 'sal']);
        $this->dontSeeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second()]);
        $this->seeInDatabase('product_variants', ['sku' => 'SAL-1', 'price_gross' => 1200]);
    }

    public function testInvalidCreateReRendersTheFormWithErrors(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => ''], Locales::second() => ['name' => 'Only English']],
            'variant'      => ['sku' => 'BAD SKU', 'price' => '24,999', 'stock_on_hand' => '1'],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $result->assertSee(lang('Catalog.validation.money'));
        // The submitted values come back
        $result->assertSee('Only English');
        $result->assertSee('24,999');
        $this->dontSeeInDatabase('product_translations', ['name' => 'Only English']);
        $this->dontSeeInDatabase('product_variants', ['sku' => 'BAD SKU']);
    }

    public function testDuplicateSkuIsRefused(): void
    {
        $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $result = $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Iné tričko']],
            'variant'      => ['sku' => 'TRICKO-1', 'price' => '10', 'stock_on_hand' => '0'],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $this->dontSeeInDatabase('product_translations', ['name' => 'Iné tričko']);
    }

    public function testEditPageShowsVariantsPriceHistoryAndLowestPrice(): void
    {
        Time::setTestNow('2026-04-01 10:00:00');
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);

        Time::setTestNow('2026-04-20 10:00:00');
        (new ProductService())->changePrice($variantId, 1990);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.priceHistory.title'));
        $result->assertSee('2026-04-01 10:00:00');
        $result->assertSee('2026-04-20 10:00:00');
        $result->assertSee(lang('Catalog.admin.variants.lowestPrice'));
        // 19,90 is the current price, 24,90 the lowest before it took effect
        $result->assertSee(format_money(1990));
        $result->assertSee(format_money(2490));
    }

    public function testUnknownProductIs404(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin())->get('admin/catalog/products/999999');
    }

    public function testAdminUpdatesAProduct(): void
    {
        $productId  = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        $categories = new CategoryService();
        $clothes    = $categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts     = $categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'active',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [
                Locales::default() => ['name' => 'Tričko Lúka biele', 'badge' => ' Bestseller ', 'slug' => '', 'short_description' => 'Krátko', 'description' => '', 'meta_title' => '', 'meta_description' => ''],
                Locales::second()  => ['name' => 'White T-shirt', 'slug' => 'white-tee', 'short_description' => '', 'description' => '', 'meta_title' => '', 'meta_description' => ''],
            ],
            'categories' => ['', (string) $shirts, (string) $clothes],
        ]);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $productId));
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'active']);
        // A corrected name keeps the published slug
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'name' => 'Tričko Lúka biele', 'badge' => 'Bestseller', 'slug' => 'tricko-luka', 'short_description' => 'Krátko']);
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second(), 'slug' => 'white-tee']);
        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $shirts, 'position' => 0]);
        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $clothes, 'position' => 1]);
    }

    public function testARemovedTranslationIsDeleted(): void
    {
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        (new ProductService())->saveTranslation($productId, Locales::second(), ['name' => 'T-shirt']);

        // The language tabs disable a removed locale's fields and send translations_removed[]
        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'               => 'active',
            'tax_class_id'         => (string) $this->taxClassId,
            'translations'         => [Locales::default() => ['name' => 'Tričko Lúka', 'slug' => '']],
            'translations_removed' => [Locales::second(), Locales::default()],
        ]);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $productId));
        $this->dontSeeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second()]);
        // The default locale always stays
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default()]);
    }

    public function testTheListFiltersProductsWithoutATranslation(): void
    {
        $translated = $this->createProduct('Tričko', 'T-1', 1000);
        $this->createProduct('Čiapka', 'C-1', 1000);
        (new ProductService())->saveTranslation($translated, Locales::second(), ['name' => 'T-shirt']);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products?missing=' . Locales::second());

        $result->assertOK();
        $result->assertSee('Čiapka');
        $result->assertDontSee('Tričko');
        $result->assertSee(lang('Catalog.admin.products.missingTranslation', [LanguageNames::name(Locales::second())]));

        // A language that is not switched on is no filter
        $all = $this->actingAs($this->admin())->get('admin/catalog/products?missing=de');
        $all->assertSee('Tričko');
    }

    public function testTheMainCategoryIsStoredFirst(): void
    {
        $productId  = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        $categories = new CategoryService();
        $clothes    = $categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $sale       = $categories->create([], [Locales::default() => ['name' => 'Výpredaj']]);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'           => 'active',
            'tax_class_id'     => (string) $this->taxClassId,
            'translations'     => [Locales::default() => ['name' => 'Tričko Lúka', 'slug' => '']],
            'categories'       => ['', (string) $clothes, (string) $sale],
            'primary_category' => (string) $sale,
        ])->assertRedirect();

        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $sale, 'position' => 0]);
        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $clothes, 'position' => 1]);

        // The form marks it
        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId)->response()->getBody();
        $this->assertStringContainsString('name="primary_category" value="' . $sale . '" checked', $body);

        // A main category that is not checked is ignored: the first checked one is main
        $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'           => 'active',
            'tax_class_id'     => (string) $this->taxClassId,
            'translations'     => [Locales::default() => ['name' => 'Tričko Lúka', 'slug' => '']],
            'categories'       => ['', (string) $clothes],
            'primary_category' => (string) $sale,
        ])->assertRedirect();

        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $clothes, 'position' => 0]);
        $this->dontSeeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $sale]);
    }

    public function testTheListFiltersByACategoryAndEverythingBelowIt(): void
    {
        $categories = new CategoryService();
        $clothes    = $categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts     = $categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);
        $gifts      = $categories->create([], [Locales::default() => ['name' => 'Darčeky']]);
        $products   = new ProductService();
        $products->setCategories($this->createProduct('Tričko', 'T-1', 1000), [$shirts]);
        $products->setCategories($this->createProduct('Šál', 'S-1', 1000), [$clothes]);
        $products->setCategories($this->createProduct('Hrnček', 'H-1', 1000), [$gifts]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products?category=' . $clothes);

        $result->assertSee('Tričko');
        $result->assertSee('Šál');
        $result->assertDontSee('Hrnček');
        $this->assertStringContainsString('<option value="' . $clothes . '" selected>', (string) $result->response()->getBody());

        // An unknown category is no filter
        $this->actingAs($this->admin())->get('admin/catalog/products?category=999999')->assertSee('Hrnček');
    }

    public function testBulkAddAndRemoveACategory(): void
    {
        $categories = new CategoryService();
        $clothes    = $categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $sale       = $categories->create([], [Locales::default() => ['name' => 'Výpredaj']]);
        $shirt      = $this->createProduct('Tričko', 'T-1', 1000);
        $scarf      = $this->createProduct('Šál', 'S-1', 1000);
        (new ProductService())->setCategories($shirt, [$clothes]);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/products/bulk-categories', [
            'product_ids'   => [(string) $shirt, (string) $scarf],
            'bulk_category' => (string) $sale,
            'bulk_action'   => 'add',
            'q'             => '',
        ]);

        // The refreshed list and a toast
        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('name="product_ids[]"', $body);
        $this->assertStringContainsString(lang('Catalog.admin.products.bulkAdded', [2]), $body);
        // Added after the main category, which stays
        $this->seeInDatabase('product_categories', ['product_id' => $shirt, 'category_id' => $clothes, 'position' => 0]);
        $this->seeInDatabase('product_categories', ['product_id' => $shirt, 'category_id' => $sale, 'position' => 1]);
        $this->seeInDatabase('product_categories', ['product_id' => $scarf, 'category_id' => $sale, 'position' => 0]);

        // Without htmx: back to the list
        $this->withHeaders([])->postAs($this->admin(), 'admin/catalog/products/bulk-categories', [
            'product_ids'   => [(string) $shirt, (string) $scarf],
            'bulk_category' => (string) $sale,
            'bulk_action'   => 'remove',
        ])->assertRedirectTo(url_to('admin-catalog-products'));

        $this->dontSeeInDatabase('product_categories', ['category_id' => $sale]);
        $this->seeInDatabase('product_categories', ['product_id' => $shirt, 'category_id' => $clothes]);
    }

    public function testABulkActionWithoutProductsOrCategoryDoesNothing(): void
    {
        $shirt = $this->createProduct('Tričko', 'T-1', 1000);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/bulk-categories', [
            'product_ids'   => [(string) $shirt],
            'bulk_category' => '999999',
            'bulk_action'   => 'add',
        ]);

        $result->assertRedirectTo(url_to('admin-catalog-products'));
        $result->assertSessionHas('error', lang('Catalog.admin.products.bulkInvalid'));
        $this->dontSeeInDatabase('product_categories', ['product_id' => $shirt]);
    }

    public function testThePickerIndentsSubcategories(): void
    {
        $productId  = $this->createProduct('Tričko', 'T-1', 1000);
        $categories = new CategoryService();
        $clothes    = $categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId)->response()->getBody();

        $this->assertStringContainsString('x-data="categoryPicker"', $body);
        $this->assertMatchesRegularExpression('#category-pick-depth-1[^>]*data-path="' . preg_quote(esc('Oblečenie › Tričká', 'attr'), '#') . '"#u', $body);
    }

    public function testTheEditPageIsSplitIntoTabs(): void
    {
        $productId = $this->createProduct('Tričko', 'T-1', 1000);

        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId)->response()->getBody();

        $this->assertStringContainsString('x-data="pageTabs" data-active=""', $body);

        foreach (['details', 'images', 'variants', 'price-history'] as $tab) {
            $this->assertStringContainsString('<section id="' . $tab . '" data-tab-panel', $body);
            $this->assertStringContainsString('href="#' . $tab . '"', $body);
        }

        // Errors of the main form open its tab
        $invalid = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'nonsense',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Tričko', 'slug' => '']],
        ]);
        $this->assertStringContainsString('data-active="details"', (string) $invalid->response()->getBody());
    }

    public function testAProductWithoutAnSkuGetsOneFromItsName(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Pletená čiapka', 'slug' => '']],
            'variant'      => ['sku' => '', 'price' => '24,90', 'stock_on_hand' => '2'],
        ]);
        $result->assertRedirect();
        $this->seeInDatabase('product_variants', ['sku' => 'PLETENA-CIAPKA', 'price_gross' => 2490]);

        // The same name again: the next free one
        $this->postAs($this->admin(), 'admin/catalog/products', [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Pletená čiapka', 'slug' => '']],
            'variant'      => ['sku' => '', 'price' => '19', 'stock_on_hand' => '0'],
        ])->assertRedirect();
        $this->seeInDatabase('product_variants', ['sku' => 'PLETENA-CIAPKA-2']);
    }

    public function testAdvancedFieldsAreCollapsedUnlessTheyHaveAnError(): void
    {
        $productId = $this->createProduct('Tričko', 'T-1', 1000);

        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/products/' . $productId)->response()->getBody();

        // The slug sits in the closed "Advanced" part, the name does not
        $this->assertMatchesRegularExpression('#<details class="form-advanced">\s*<summary>' . preg_quote(lang('Catalog.admin.advanced.title'), '#') . '.*?id="translations-sk-slug"#s', $body);
        $this->assertDoesNotMatchRegularExpression('#<details class="form-advanced">(?:(?!</details>).)*id="translations-sk-name"#s', $body);

        $invalid = (string) $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'active',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Tričko', 'slug' => str_repeat('a', 200)]],
        ])->response()->getBody();

        $this->assertMatchesRegularExpression('#<details class="form-advanced" open>\s*<summary>' . preg_quote(lang('Catalog.admin.advanced.title'), '#') . '#', $invalid);
    }

    public function testUncheckingAllCategoriesClearsThem(): void
    {
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);
        $category  = (new CategoryService())->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        (new ProductService())->setCategories($productId, [$category]);

        $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Tričko Lúka']],
            'categories'   => [''],
        ])->assertRedirect();

        $this->dontSeeInDatabase('product_categories', ['product_id' => $productId]);
    }

    public function testInvalidUpdateReRendersTheFormWithErrors(): void
    {
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'sold-out',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => ''], Locales::second() => ['meta_title' => 'Only a meta title']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $result->assertSee('Only a meta title');
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'name' => 'Tričko Lúka']);
        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'draft']);
    }

    public function testTakenSlugIsShownOnTheLocaleField(): void
    {
        $this->createProduct('Mikina', 'MIKINA-1', 4990);
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $productId, [
            'status'       => 'draft',
            'tax_class_id' => (string) $this->taxClassId,
            'translations' => [Locales::default() => ['name' => 'Tričko Lúka', 'slug' => 'mikina']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.validation.slugTaken', ['mikina']));
        $result->assertSee('is-invalid');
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
