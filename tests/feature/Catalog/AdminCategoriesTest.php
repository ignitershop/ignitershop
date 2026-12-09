<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;

/**
 * @internal
 */
final class AdminCategoriesTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private CategoryService $categories;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categories = new CategoryService();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/catalog/categories');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/categories');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testAdminSeesTheTreeWithProductCounts(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts  = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $products   = new ProductService();
        $productId  = $products->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Tričko']], ['sku' => 'T-1', 'price_gross' => 100]);
        $products->setCategories($productId, [$shirts]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/categories');

        $result->assertOK();
        $result->assertSee('Oblečenie');
        $result->assertSee('Tričká');
        $result->assertSeeLink('Tričká');

        // Nested sortable lists: the child sits in its parent's list
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('x-sort="move($item, $position, null)"', $body);
        $this->assertStringContainsString('x-sort="move($item, $position, ' . $clothes . ')"', $body);
        $this->assertMatchesRegularExpression('#data-category-id="' . $clothes . '".*x-sort="move\(\$item, \$position, ' . $clothes . '\)".*data-category-id="' . $shirts . '"#s', $body);
    }

    public function testAnEmptyTreeInvitesTheFirstCategory(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/categories');

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.categories.emptyHint'));
        $result->assertDontSeeElement('.category-tree');
    }

    public function testDragAndDropPlacesACategoryAndAnswersWithAToast(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Tričká']]);
        $hats     = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/place', [
            'category_id' => (string) $hats,
            'parent_id'   => (string) $clothing,
            'position'    => '0',
        ]);

        $result->assertOK();
        $this->seeInDatabase('categories', ['id' => $hats, 'parent_id' => $clothing, 'position' => 0]);
        $this->seeInDatabase('categories', ['id' => $shirts, 'parent_id' => $clothing, 'position' => 1]);

        // A toast and the regenerated CSRF token, both out of band
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('hx-swap-oob="beforeend:#admin-toasts"', $body);
        $this->assertStringContainsString(lang('Catalog.admin.categories.placed'), $body);
        $this->assertStringContainsString('name="' . csrf_token() . '" value="' . csrf_hash() . '" hx-swap-oob=', $body);
        $this->assertStringNotContainsString('<html', $body);
    }

    public function testDragAndDropToTheTopLevel(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/categories/place', [
            'category_id' => (string) $shirts,
            'parent_id'   => '',
            'position'    => '0',
        ]);

        // Without htmx: back to the tree
        $result->assertRedirectTo(url_to('admin-catalog-categories'));
        $this->seeInDatabase('categories', ['id' => $shirts, 'parent_id' => null, 'position' => 0]);
        $this->seeInDatabase('categories', ['id' => $clothing, 'parent_id' => null, 'position' => 1]);
    }

    public function testAMoveIntoItsOwnBranchReloadsTheTree(): void
    {
        $clothing = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts   = $this->categories->create(['parent_id' => $clothing], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/place', [
            'category_id' => (string) $clothing,
            'parent_id'   => (string) $shirts,
            'position'    => '0',
        ]);

        $this->assertSame('true', $result->response()->getHeaderLine('HX-Refresh'));
        $this->assertSame(lang('Catalog.validation.categoryCycle'), session('error'));
        $this->seeInDatabase('categories', ['id' => $clothing, 'parent_id' => null]);
    }

    public function testAnUnknownCategoryCannotBePlaced(): void
    {
        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/place', [
            'category_id' => '999999',
            'parent_id'   => '',
            'position'    => '-1',
        ]);

        $this->assertSame('true', $result->response()->getHeaderLine('HX-Refresh'));
        $this->assertSame(lang('Catalog.admin.categories.placeFailed'), session('error'));
    }

    public function testTheSwitchShowsAndHidesACategory(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/' . $hats . '/active', ['is_active' => '0']);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.categories.hidden'));
        $this->seeInDatabase('categories', ['id' => $hats, 'is_active' => 0]);

        $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/' . $hats . '/active', ['is_active' => '1']);
        $this->seeInDatabase('categories', ['id' => $hats, 'is_active' => 1]);
    }

    public function testTheSwitchOfAnUnknownCategoryIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->postAs($this->admin(), 'admin/catalog/categories/999999/active', ['is_active' => '1']);
    }

    public function testAdminCreatesACategory(): void
    {
        $parent = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);

        $this->categories->create(['parent_id' => $parent], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/categories', [
            'parent_id'    => (string) $parent,
            'is_active'    => '1',
            'translations' => [
                Locales::default() => ['name' => 'Mikiny', 'slug' => '', 'description' => 'Teplé'],
                Locales::second()  => ['name' => 'Hoodies', 'slug' => ''],
            ],
        ]);

        $result->assertRedirectTo(url_to('admin-catalog-categories'));
        $categoryId = (int) $this->grabFromDatabase('category_translations', 'category_id', ['slug' => 'mikiny']);
        // At the end of its level, after Tričká
        $this->seeInDatabase('categories', ['id' => $categoryId, 'parent_id' => $parent, 'position' => 1, 'is_active' => 1]);
        $this->seeInDatabase('category_translations', ['category_id' => $categoryId, 'locale' => Locales::default(), 'description' => 'Teplé']);
        $this->seeInDatabase('category_translations', ['category_id' => $categoryId, 'locale' => Locales::second(), 'slug' => 'hoodies']);
    }

    public function testInvalidCategoryReRendersTheForm(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/categories', [
            'parent_id'    => '999999',
            'position'     => 'first',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => '']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $this->dontSeeInDatabase('categories', ['parent_id' => 999999]);
    }

    public function testAdminEditsAndMovesACategory(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts  = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);
        $gifts   = $this->categories->create([], [Locales::default() => ['name' => 'Darčeky']]);

        $this->actingAs($this->admin())->get('admin/catalog/categories/' . $gifts)->assertOK();

        $result = $this->postAs($this->admin(), 'admin/catalog/categories/' . $gifts, [
            'parent_id'    => (string) $clothes,
            'is_active'    => '0',
            'translations' => [Locales::default() => ['name' => 'Darčeky a doplnky', 'slug' => '']],
        ]);

        // Under the new parent it goes after the children already there
        $result->assertRedirectTo(url_to('admin-catalog-categories'));
        $this->seeInDatabase('categories', ['id' => $shirts, 'parent_id' => $clothes, 'position' => 0]);
        $this->seeInDatabase('categories', ['id' => $gifts, 'parent_id' => $clothes, 'position' => 1, 'is_active' => 0]);
        $this->seeInDatabase('category_translations', ['category_id' => $gifts, 'name' => 'Darčeky a doplnky', 'slug' => 'darceky']);
    }

    public function testARemovedTranslationIsDeletedAndAnUntouchedOneStays(): void
    {
        $hats  = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky'], Locales::second() => ['name' => 'Hats']]);
        $gifts = $this->categories->create([], [Locales::default() => ['name' => 'Darčeky'], Locales::second() => ['name' => 'Gifts']]);

        $this->postAs($this->admin(), 'admin/catalog/categories/' . $hats, [
            'parent_id'            => '',
            'is_active'            => '1',
            'translations'         => [Locales::default() => ['name' => 'Čiapky', 'slug' => '']],
            'translations_removed' => [Locales::second()],
        ])->assertRedirectTo(url_to('admin-catalog-categories'));

        $this->dontSeeInDatabase('category_translations', ['category_id' => $hats, 'locale' => Locales::second()]);

        // Still submitted: the removal is ignored
        $this->postAs($this->admin(), 'admin/catalog/categories/' . $gifts, [
            'parent_id'            => '',
            'is_active'            => '1',
            'translations'         => [Locales::default() => ['name' => 'Darčeky', 'slug' => ''], Locales::second() => ['name' => 'Gifts', 'slug' => '']],
            'translations_removed' => [Locales::second()],
        ]);

        $this->seeInDatabase('category_translations', ['category_id' => $gifts, 'locale' => Locales::second(), 'name' => 'Gifts']);
    }

    public function testTheFormHasLanguageTabsAndASearchPreview(): void
    {
        $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/categories/' . $hats);
        $body   = (string) $result->response()->getBody();

        $result->assertOK();
        $this->assertStringContainsString('x-data="translationTabs"', $body);
        // English has no translation yet: added on demand, its fields disabled until then
        $this->assertStringContainsString('data-added="' . esc('["' . Locales::default() . '"]', 'attr') . '"', $body);
        $this->assertStringContainsString('x-bind:disabled="!isAdded(\'' . Locales::second() . '\')"', $body);
        $this->assertStringContainsString('name="translations_removed[]" value="' . Locales::second() . '" disabled', $body);
        $this->assertStringContainsString(url_to('admin-catalog-seo-preview'), $body);
        // The order is set by dragging, not typed in: position is only a hidden field
        $this->assertStringNotContainsString('type="number"', $body);
        $this->assertStringContainsString('<input type="hidden" name="position"', $body);
    }

    public function testTheFormPlacesTheCategoryInATreeWithoutItsOwnBranch(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts  = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);
        $this->categories->create(['parent_id' => $shirts], [Locales::default() => ['name' => 'Tielka']]);
        $this->categories->create([], [Locales::default() => ['name' => 'Darčeky']]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/categories/' . $shirts);
        $body   = (string) $result->response()->getBody();
        $tree   = substr($body, (int) strpos($body, 'category-placement-tree'), (int) strpos($body, 'category-parent-select') - (int) strpos($body, 'category-placement-tree'));

        $result->assertOK();
        $this->assertStringContainsString('x-data="categoryPlacement"', $body);
        // The edited category is the one row to drag, where it is now: first under Oblečenie
        $this->assertMatchesRegularExpression('#Oblečenie</span>(?:(?!<li).)*x-sort="place\(\$position, ' . $clothes . '\)"(?:(?!<li).)*<li class="category-node is-current"#s', $tree);
        $this->assertStringContainsString('Darčeky', $tree);
        // Its own subcategory moves with it, so it is not a place to drop it
        $this->assertStringNotContainsString('Tielka', $tree);
        $this->assertSame(1, substr_count($tree, 'is-current'));
    }

    public function testDraggingInTheFormPlacesTheCategoryOnSave(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts  = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);
        $hoodies = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Mikiny']]);
        $gifts   = $this->categories->create([], [Locales::default() => ['name' => 'Darčeky']]);

        $this->postAs($this->admin(), 'admin/catalog/categories/' . $gifts, [
            'parent_id'    => (string) $clothes,
            'position'     => '0',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Darčeky', 'slug' => '']],
        ])->assertRedirectTo(url_to('admin-catalog-categories'));

        $this->seeInDatabase('categories', ['id' => $gifts, 'parent_id' => $clothes, 'position' => 0]);
        $this->seeInDatabase('categories', ['id' => $shirts, 'position' => 1]);
        $this->seeInDatabase('categories', ['id' => $hoodies, 'position' => 2]);

        // A new one dropped between them
        $this->postAs($this->admin(), 'admin/catalog/categories', [
            'parent_id'    => (string) $clothes,
            'position'     => '1',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Šály', 'slug' => '']],
        ])->assertRedirectTo(url_to('admin-catalog-categories'));

        $scarves = (int) $this->grabFromDatabase('category_translations', 'category_id', ['slug' => 'saly']);
        $this->seeInDatabase('categories', ['id' => $scarves, 'parent_id' => $clothes, 'position' => 1]);
        $this->seeInDatabase('categories', ['id' => $shirts, 'position' => 2]);
    }

    public function testANewCategoryIsMarkedAtTheEndOfTheChosenParent(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $body = (string) $this->actingAs($this->admin())->get('admin/catalog/categories/new?parent_id=' . $clothes)->response()->getBody();

        $this->assertMatchesRegularExpression('#Tričká</span>.*?</li>\s*<li class="category-node is-current"#s', $body);
        $this->assertStringContainsString(lang('Catalog.admin.categories.thisCategory'), $body);
    }

    public function testTheImageCanBeTakenAway(): void
    {
        $fixtures              = new ImageFixtures();
        $config                = new CategoryImages();
        $config->originalsPath = $fixtures->root() . 'originals/';
        $config->publicPath    = $fixtures->root() . 'public/';
        Factories::injectMock('config', CategoryImages::class, $config);

        try {
            $hats = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
            $this->categories->setImage($hats, $fixtures->jpeg(800, 600));

            $form = (string) $this->actingAs($this->admin())->get('admin/catalog/categories/' . $hats)->response()->getBody();
            $this->assertStringContainsString('enctype="multipart/form-data"', $form);
            $this->assertStringContainsString('class="category-image-preview', $form);

            $this->postAs($this->admin(), 'admin/catalog/categories/' . $hats, [
                'parent_id'    => '',
                'is_active'    => '1',
                'remove_image' => '1',
                'translations' => [Locales::default() => ['name' => 'Čiapky', 'slug' => '']],
            ])->assertRedirectTo(url_to('admin-catalog-categories'));

            $this->seeInDatabase('categories', ['id' => $hats, 'image_path' => null]);
        } finally {
            $fixtures->cleanUp();
            Factories::reset('config');
        }
    }

    public function testTheProductsOfACategoryAreOrderedByDragging(): void
    {
        $hats       = $this->categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $products   = new ProductService();
        $make       = static fn (string $name, string $sku): int => $products->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => $name]], ['sku' => $sku, 'price_gross' => 100]);
        $first      = $make('Prvá', 'FIRST-1');
        $second     = $make('Druhá', 'SECOND-1');
        $products->setCategories($first, [$hats]);
        $products->setCategories($second, [$hats]);

        $page = $this->actingAs($this->admin())->get('admin/catalog/categories/' . $hats . '/products');
        $page->assertOK();
        $this->assertMatchesRegularExpression('#Prvá.*Druhá#s', (string) $page->response()->getBody());

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/categories/' . $hats . '/products', ['order' => $second . ',' . $first . ',x']);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.categories.productsOrdered'));
        $this->seeInDatabase('product_categories', ['product_id' => $second, 'category_id' => $hats, 'sort_order' => 0]);
        $this->seeInDatabase('product_categories', ['product_id' => $first, 'category_id' => $hats, 'sort_order' => 1]);
    }

    public function testCategoryChangesAreAudited(): void
    {
        $admin = $this->admin();

        $this->postAs($admin, 'admin/catalog/categories', [
            'parent_id'    => '',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Čiapky', 'slug' => '']],
        ])->assertRedirect();
        $hats = (int) $this->grabFromDatabase('category_translations', 'category_id', ['slug' => 'ciapky']);

        $this->postAs($admin, 'admin/catalog/categories/' . $hats . '/delete')->assertRedirect();

        $this->seeInDatabase('audit_logs', ['subject_type' => 'category', 'subject_id' => $hats, 'action' => 'category.created', 'user_id' => $admin->id]);
        $this->seeInDatabase('audit_logs', ['subject_type' => 'category', 'subject_id' => $hats, 'action' => 'category.deleted']);
    }

    public function testACategoryBecomesASectionForBusinesses(): void
    {
        $this->postAs($this->admin(), 'admin/catalog/categories', [
            'parent_id'    => '',
            'is_active'    => '1',
            'is_business'  => '1',
            'translations' => [Locales::default() => ['name' => 'Pre firmy', 'slug' => '']],
        ])->assertRedirect();

        $business = (int) $this->grabFromDatabase('category_translations', 'category_id', ['slug' => 'pre-firmy']);
        $this->seeInDatabase('categories', ['id' => $business, 'is_business' => 1]);

        $this->postAs($this->admin(), 'admin/catalog/categories/' . $business, [
            'parent_id'    => '',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Pre firmy', 'slug' => '']],
        ])->assertRedirect();
        $this->seeInDatabase('categories', ['id' => $business, 'is_business' => 0]);
    }

    public function testMovingUnderItsOwnChildIsRefused(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $shirts  = $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/categories/' . $clothes, [
            'parent_id'    => (string) $shirts,
            'position'     => '0',
            'is_active'    => '1',
            'translations' => [Locales::default() => ['name' => 'Oblečenie']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.validation.categoryCycle'));
        $this->seeInDatabase('categories', ['id' => $clothes, 'parent_id' => null]);
    }

    public function testCategoryWithChildrenIsNotDeleted(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);
        $this->categories->create(['parent_id' => $clothes], [Locales::default() => ['name' => 'Tričká']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/categories/' . $clothes . '/delete');

        $result->assertRedirectTo(url_to('admin-catalog-categories'));
        $result->assertSessionHas('error', lang('Catalog.admin.categories.hasChildren'));
        $this->seeInDatabase('categories', ['id' => $clothes]);
    }

    public function testLeafCategoryIsDeleted(): void
    {
        $clothes = $this->categories->create([], [Locales::default() => ['name' => 'Oblečenie']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/categories/' . $clothes . '/delete');

        $result->assertRedirectTo(url_to('admin-catalog-categories'));
        $result->assertSessionHas('message', lang('Catalog.admin.categories.deleted'));
        $this->dontSeeInDatabase('categories', ['id' => $clothes]);
    }
}
