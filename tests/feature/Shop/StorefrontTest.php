<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use Closure;
use CodeIgniter\Config\Factories;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\PriceTiers;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class StorefrontTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use VatModeFixtures;

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private CategoryService $categories;
    private int $taxClassId;

    /**
     * @var (Closure(): void)|null
     */
    private ?Closure $toEnglish = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->categories = new CategoryService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        if ($this->toEnglish instanceof Closure) {
            Events::removeListener('post_controller_constructor', $this->toEnglish);
        }
        Time::setTestNow();
        $this->forgetVatMode();

        parent::tearDown();
    }

    public function testHomeListsActiveProductsOnly(): void
    {
        $this->product('Aktívne tričko', 'Active T-shirt', 'TEE-1', 2490);
        $this->product('Rozpracované tričko', 'Draft T-shirt', 'TEE-2', 2490, 'draft');
        $this->product('Archivované tričko', 'Archived T-shirt', 'TEE-3', 2490, 'archived');
        $deleted = $this->product('Zmazané tričko', 'Deleted T-shirt', 'TEE-4', 2490);
        $this->db->table('products')->where('id', $deleted)->update(['deleted_at' => Time::now()->toDateTimeString()]);

        $result = $this->get('/');

        $result->assertOK();
        $result->assertSee('Aktívne tričko');
        $result->assertSee(format_money(2490));
        $this->assertInBody($result, 'href="' . url_to('shop-product', 'aktivne-tricko') . '"');
        $result->assertDontSee('Rozpracované tričko');
        $result->assertDontSee('Archivované tričko');
        $result->assertDontSee('Zmazané tričko');
    }

    public function testTheCardButtonNameStartsWithItsVisibleText(): void
    {
        $this->product('Aktívne tričko', 'Active T-shirt', 'TEE-1', 2490);

        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString(
            'aria-label="' . esc(lang('Shop.card.add') . ': Aktívne tričko', 'attr') . '">' . esc(lang('Shop.card.add')) . '</button>',
            $body,
        );
    }

    public function testTheWishlistLinkNameHoldsTheVisibleCount(): void
    {
        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString('<span class="sr-only">' . esc(lang('Wishlist.page.title')) . ':</span>', $body);
        $this->assertMatchesRegularExpression('~<span id="wishlist-count"[^>]*>0</span>~', $body);
        $this->assertDoesNotMatchRegularExpression('~<a [^>]*data-wishlist-link[^>]*aria-label~', $body);
    }

    public function testHomeLeavesOutProductsOnlyForBusinesses(): void
    {
        $shop     = $this->category('Darčeky', 'Gifts');
        $business = $this->categories->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy']]);
        $this->product('Paper garland', 'Garland', 'GAR-1', 2500, 'active', [], [$shop]);
        $this->product('Reklamné pero', 'Promo pen', 'PEN-9', 90, 'active', [], [$business]);
        $this->product('Pero aj do obchodu', 'Pen in both', 'PEN-8', 190, 'active', [], [$business, $shop]);

        $newest = preg_match('#<section[^>]*aria-labelledby="home-newest".*?</section>#s', (string) $this->get('/')->response()->getBody(), $m) === 1 ? $m[0] : '';

        $this->assertStringContainsString('Paper garland', $newest);
        $this->assertStringContainsString('Pero aj do obchodu', $newest);
        $this->assertStringNotContainsString('Reklamné pero', $newest);
    }

    public function testHomeMainButtonGoesToAllProducts(): void
    {
        $this->category('Darčeky', 'Gifts');

        $body = (string) $this->get('/')->response()->getBody();

        // Not the first category: all the shop's products
        $this->assertStringContainsString('<a href="' . esc(url_to('search'), 'attr') . '" class="btn btn-primary">' . lang('Shop.home.shopNow') . ' →</a>', $body);
    }

    public function testHomeMainButtonUsesItsUrlWithoutALabel(): void
    {
        $this->category('Darčeky', 'Gifts');
        service('settings')->set('Home.heroPrimaryUrl', '/c/darceky');

        $body = (string) $this->get('/')->response()->getBody();

        $this->assertStringContainsString('<a href="' . esc(site_url('c/darceky'), 'attr') . '" class="btn btn-primary">' . lang('Shop.home.shopNow') . ' →</a>', $body);
    }

    public function testHomeListsTopLevelCategories(): void
    {
        $parent = $this->category('Doplnky', 'Accessories');
        $this->category('Čiapky', 'Hats', $parent);
        $this->category('Skryté', 'Hidden', null, false);

        $result = $this->get('/');
        $body   = (string) $result->response()->getBody();

        // The header menu lists the top categories, a subcategory in its panel
        $nav = preg_match('#<nav id="site-nav".*?</nav>#s', $body, $match) === 1 ? $match[0] : '';
        $this->assertMatchesRegularExpression('#<li class="group/navitem relative"[^>]*>\s*<div[^>]*>\s*<a href="' . preg_quote(url_to('shop-category', 'doplnky'), '#') . '"#', $nav);
        $this->assertStringContainsString('id="site-nav-0"', $nav);
        $result->assertDontSee('Skryté');
    }

    public function testCategoryPillsSwitchBetweenSubcategories(): void
    {
        $parent = $this->category('Doplnky', 'Accessories');
        $this->category('Čiapky', 'Hats', $parent);
        $this->category('Šály', 'Scarves', $parent);

        $pills = static fn (string $body): string => preg_match('#<nav[^>]*data-category-pills>.*?</nav>#s', $body, $m) === 1 ? $m[0] : '';

        // In the parent: "All" is current, then its subcategories
        $nav = $pills((string) $this->get('c/doplnky')->response()->getBody());
        $this->assertMatchesRegularExpression('#href="' . preg_quote(url_to('shop-category', 'doplnky'), '#') . '"[^>]*aria-current="page">' . preg_quote(esc(lang('Shop.category.all')), '#') . '<#', $nav);
        $this->assertStringContainsString(url_to('shop-category', 'doplnky/ciapky'), $nav);

        // In a subcategory: its siblings, "All" leads back to the parent
        $nav = $pills((string) $this->get('c/doplnky/saly')->response()->getBody());
        $this->assertMatchesRegularExpression('#href="' . preg_quote(url_to('shop-category', 'doplnky/saly'), '#') . '"[^>]*aria-current="page">Šály<#', $nav);
        $this->assertStringContainsString('href="' . url_to('shop-category', 'doplnky') . '"', $nav);

        // A top category without subcategories has none
        $this->category('Tričká', 'T-shirts');
        $this->assertStringNotContainsString('data-category-pills', (string) $this->get('c/tricka')->response()->getBody());
    }

    public function testTheHeaderMenuOpensSubcategories(): void
    {
        $parent = $this->category('Doplnky', 'Accessories');
        $this->category('Čiapky', 'Hats', $parent);
        $this->category('Tričká', 'T-shirts');
        $this->category('Skryté', 'Hidden', $parent, false);

        $body = (string) $this->get('/')->response()->getBody();
        $nav  = preg_match('#<nav id="site-nav".*?</nav>#s', $body, $match) === 1 ? $match[0] : '';

        // Only a category with subcategories has the arrow and the panel
        $this->assertSame(1, substr_count($nav, 'x-on:click="toggle()"'));
        $this->assertStringContainsString('aria-label="' . esc(lang('Shop.nav.submenu', ['Doplnky']), 'attr') . '"', $nav);
        $this->assertMatchesRegularExpression('#id="site-nav-0".*?' . preg_quote(url_to('shop-category', 'doplnky/ciapky'), '#') . '.*?' . preg_quote(esc(lang('Shop.nav.allIn', ['Doplnky'])), '#') . '#s', $nav);
        $this->assertStringNotContainsString('Skryté', $nav);
    }

    public function testProductPageShowsVariantsPriceStockAndSeo(): void
    {
        $productId = $this->product('Tričko Lúka', 'Lúka T-shirt', 'TEE-S', 2490, 'active', [
            'short_description' => 'Bavlnené tričko.',
            'meta_description'  => 'Tričko z bio bavlny.',
        ]);
        $this->products->addVariant($productId, ['sku' => 'TEE-M', 'price_gross' => 2690, 'track_stock' => 1, 'stock_on_hand' => 0]);

        $result = $this->get('p/tricko-luka');

        $result->assertOK();
        $result->assertSeeElement('h1');
        // No meta title of its own: the suggestion, name and shop
        $this->assertInBody($result, '<title>' . esc(lang('Catalog.seo.title', ['Tričko Lúka', (string) setting('Shop.name')])) . '</title>');
        $this->assertInBody($result, '<meta name="description" content="Tričko z bio bavlny.">');
        $this->assertInBody($result, '<link rel="canonical" href="' . url_to('shop-product', 'tricko-luka') . '">');
        $result->assertSee(format_money(2490));
        $result->assertSee(format_money(2690));
        $result->assertSee(lang('Shop.stock.in_stock'));
        $result->assertSee(lang('Shop.stock.out_of_stock'));
        $this->assertInBody($result, 'name="variant_id"');
        $this->assertInBody($result, 'name="quantity"');
        $this->assertNotInBody($result, 'data-omnibus');
    }

    public function testAVatPayerLabelsPricesIncludingVat(): void
    {
        $this->sellerIsVatPayer();
        $this->product('Tričko Lúka', 'Lúka T-shirt', 'TEE-S', 2490);

        $result = $this->get('p/tricko-luka');

        $result->assertOK();
        $result->assertSee(lang('Shop.price.vatIncluded'));
        $this->assertInBody($result, 'data-vat-included');
    }

    public function testANonVatPayerDoesNotClaimVat(): void
    {
        $this->sellerIsVatPayer(false);
        $this->product('Tričko Lúka', 'Lúka T-shirt', 'TEE-S', 2490);

        $result = $this->get('p/tricko-luka');

        $result->assertOK();
        $result->assertSee(format_money(2490));
        $result->assertDontSee(lang('Shop.price.vatIncluded'));
        $this->assertNotInBody($result, 'data-vat-included');
        $this->assertNotInBody($result, 'valueAddedTaxIncluded');
    }

    public function testAddToCartFormIsDisabledWithoutTheCartRoute(): void
    {
        $this->product('Hrnček', 'Mug', 'MUG-1', 1290);

        $result = $this->get('p/hrncek');

        if (route_to('cart-add') !== false) {
            $this->assertInBody($result, 'action="' . url_to('cart-add') . '"');

            return;
        }

        $this->assertInBody($result, 'disabled');
        $result->assertSee(lang('Shop.product.cartSoon'));
        $this->assertNotInBody($result, 'action=');
    }

    public function testDraftProductIsNotFound(): void
    {
        $this->product('Tajný produkt', 'Secret product', 'SECRET-1', 990, 'draft');

        $this->expectException(PageNotFoundException::class);

        $this->get('p/tajny-produkt');
    }

    public function testUnknownProductIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get('p/neexistuje');
    }

    public function testOmnibusLineAppearsOnlyWithADiscount(): void
    {
        Time::setTestNow('2026-05-01 10:00:00');
        $discounted = $this->product('Zľavnené tričko', 'Discounted T-shirt', 'SALE-1', 2000);
        $this->product('Bežné tričko', 'Regular T-shirt', 'REG-1', 2000);

        Time::setTestNow('2026-05-20 10:00:00');
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SALE-1']);
        $this->products->changePrice($variantId, 1800);

        Time::setTestNow('2026-06-10 10:00:00');
        $this->products->changePrice($variantId, 1500);
        model(ProductVariantModel::class, false)->update($variantId, ['compare_at_price_gross' => 2000]);
        $this->assertGreaterThan(0, $discounted);

        $sale = $this->get('p/zlavnene-tricko');
        $this->assertInBody($sale, '<s class="text-stone-500">' . format_money(2000) . '</s>');
        $sale->assertSee(format_money(1500));
        $sale->assertSee(lang('Shop.price.lowestPrior', [format_money(1800)]));

        $regular = $this->get('p/bezne-tricko');
        $this->assertNotInBody($regular, 'data-omnibus');
        $regular->assertDontSee(lang('Shop.price.lowestPrior', [format_money(2000)]));

        // The listing shows the discount, so it shows the Omnibus line too.
        $home = $this->get('/');
        $home->assertSee(lang('Shop.price.lowestPrior', [format_money(1800)]));
    }

    public function testCompareAtPriceNotAboveThePriceIsNoDiscount(): void
    {
        $this->product('Hrnček', 'Mug', 'MUG-1', 1290);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'MUG-1']);
        model(ProductVariantModel::class, false)->update($variantId, ['compare_at_price_gross' => 1290]);

        $result = $this->get('p/hrncek');

        $this->assertNotInBody($result, '<s ');
        $this->assertNotInBody($result, 'data-omnibus');
    }

    public function testCategoryListsProductsOfItsSubcategories(): void
    {
        $accessories = $this->category('Doplnky', 'Accessories');
        $hats        = $this->category('Čiapky', 'Hats', $accessories);
        $other       = $this->category('Tričká', 'T-shirts');

        $this->product('Taška', 'Tote bag', 'TOTE-1', 1590, 'active', [], [$accessories]);
        $this->product('Šiltovka', 'Cap', 'CAP-1', 1790, 'active', [], [$hats]);
        $this->product('Tričko', 'T-shirt', 'TEE-1', 2490, 'active', [], [$other]);
        $this->product('Návrh čiapky', 'Draft hat', 'HAT-DRAFT', 990, 'draft', [], [$hats]);

        $result = $this->get('c/doplnky');

        $result->assertOK();
        $result->assertSee('Taška');
        $result->assertSee('Šiltovka');
        $this->assertNotInBody($result, '>Tričko<');
        $result->assertDontSee('Návrh čiapky');
        $this->assertInBody($result, 'href="' . url_to('shop-category', 'doplnky/ciapky') . '"');
        $this->assertInBody($result, '<link rel="canonical" href="' . url_to('shop-category', 'doplnky') . '">');

        $hatsPage = $this->get('c/doplnky/ciapky');
        $hatsPage->assertSee('Šiltovka');
        $hatsPage->assertDontSee('Taška');
    }

    public function testCategoryAndProductShowTheirBreadcrumbs(): void
    {
        $accessories = $this->category('Doplnky', 'Accessories');
        $hats        = $this->category('Čiapky', 'Hats', $accessories);
        $sale        = $this->category('Výpredaj', 'Sale');
        $this->product('Šiltovka', 'Cap', 'CAP-1', 1790, 'active', [], [$hats, $sale]);

        $category = $this->get('c/doplnky/ciapky');
        $this->assertMatchesRegularExpression('#<nav aria-label="' . preg_quote(esc(lang('Shop.breadcrumbs.label'), 'attr'), '#') . '".*?' . preg_quote(lang('Shop.breadcrumbs.home'), '#') . '.*?Doplnky.*?<span aria-current="page"[^>]*>Čiapky</span>#s', (string) $category->response()->getBody());
        $this->assertInBody($category, '"@type":"BreadcrumbList"');

        // The main category (the first one) gives the product its path
        $product = (string) $this->get('p/siltovka')->response()->getBody();
        $this->assertMatchesRegularExpression('#Doplnky</a>.*?Čiapky</a>.*?<span aria-current="page"[^>]*>Šiltovka</span>#s', $product);
        $this->assertStringContainsString('"@type":"Product"', $product);
        $this->assertMatchesRegularExpression('#"position":3,"name":"Čiapky","item":"[^"]*/c/doplnky/ciapky"#', $product);
        // The other category is in the header menu, not in the path
        $this->assertStringNotContainsString('Výpredaj', $this->breadcrumbsOf($product));
    }

    public function testAHiddenMainCategoryGivesWayToTheNextVisibleOne(): void
    {
        $hidden = $this->category('Skryté', 'Hidden', null, false);
        $sale   = $this->category('Výpredaj', 'Sale');
        $this->product('Šiltovka', 'Cap', 'CAP-1', 1790, 'active', [], [$hidden, $sale]);

        $product = (string) $this->get('p/siltovka')->response()->getBody();

        $this->assertStringContainsString('Výpredaj</a>', $this->breadcrumbsOf($product));
        $this->assertStringNotContainsString('Skryté', $product);
    }

    public function testACategoryImageIsTheSharingImage(): void
    {
        $fixtures              = new ImageFixtures();
        $config                = new CategoryImages();
        $config->originalsPath = $fixtures->root() . 'originals/';
        $config->publicPath    = $fixtures->root() . 'public/';
        Factories::injectMock('config', CategoryImages::class, $config);

        try {
            $accessories = $this->category('Doplnky', 'Accessories');
            $this->category('Tričká', 'T-shirts');
            $this->categories->setImage($accessories, $fixtures->jpeg(1600, 900));
            $path = (string) $this->grabFromDatabase('categories', 'image_path', ['id' => $accessories]);

            // The sharing image of its page
            $page = $this->get('c/doplnky');
            $this->assertInBody($page, '<meta property="og:image" content="' . base_url($config->publicUrl . $path . '-1200.jpg') . '">');
            $this->get('c/tricka')->assertDontSee('property="og:image"');
        } finally {
            $fixtures->cleanUp();
            Factories::reset('config');
        }
    }

    public function testACategoryShowsItsRecommendedOrderFirst(): void
    {
        $accessories = $this->category('Doplnky', 'Accessories');
        $hats        = $this->category('Čiapky', 'Hats', $accessories);
        $bag         = $this->product('Taška', 'Bag', 'BAG-1', 1590, 'active', [], [$accessories]);
        $belt        = $this->product('Opasok', 'Belt', 'BELT-1', 990, 'active', [], [$accessories]);
        $this->product('Šiltovka', 'Cap', 'CAP-1', 1790, 'active', [], [$hats]);
        $this->products->orderInCategory($accessories, [$belt, $bag]);

        // Recommended by default: the category's own order, then its subcategories' products
        $body = (string) $this->get('c/doplnky')->response()->getBody();
        $this->assertMatchesRegularExpression('#Opasok.*Taška.*Šiltovka#s', $body);
        $this->assertStringContainsString('aria-current="true">' . lang('Shop.sort.recommended') . '<', $body);

        $this->products->orderInCategory($accessories, [$bag, $belt]);
        $this->assertMatchesRegularExpression('#Taška.*Opasok.*Šiltovka#s', (string) $this->get('c/doplnky')->response()->getBody());

        // Newest is still there, and in the URL since it is not the default
        $this->assertMatchesRegularExpression('#Šiltovka.*Opasok.*Taška#s', (string) $this->get('c/doplnky?sort=newest')->response()->getBody());
    }

    public function testASectionForBusinessesShowsPricesWithoutVat(): void
    {
        $this->sellerIsVatPayer();
        $business = $this->categories->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy'], Locales::second() => ['name' => 'For businesses']]);
        $pens     = $this->category('Perá', 'Pens', $business);
        $retail   = $this->category('Doplnky', 'Accessories');
        $this->product('Hliníkové pero', 'Pen', 'PEN-1', 96, 'active', [], [$pens]);
        $this->product('Taška', 'Bag', 'BAG-1', 2460, 'active', [], [$retail]);

        // 0,96 € with 23 % VAT is 0,78 € without it, below the parent too
        $list = (string) $this->get('c/pre-firmy/pera')->response()->getBody();
        $this->assertStringContainsString(lang('Shop.price.withoutVat', [format_money(78)]), $list);
        $this->assertStringContainsString(lang('Shop.price.withVat', [format_money(96)]), $list);
        $this->assertStringContainsString(lang('Shop.price.netNote'), $list);

        $product = (string) $this->get('p/hlinikove-pero')->response()->getBody();
        $this->assertStringContainsString(lang('Shop.price.withoutVat', [format_money(78)]), $product);
        $this->assertStringNotContainsString('data-vat-included', $product);

        // The rest of the shop is unchanged
        $bag = (string) $this->get('p/taska')->response()->getBody();
        $this->assertStringNotContainsString(lang('Shop.price.withoutVat', [format_money(2000)]), $bag);
        $this->assertStringContainsString('data-vat-included', $bag);
    }

    public function testQuantityPricesShowAsATable(): void
    {
        $this->sellerIsVatPayer();
        $business  = $this->categories->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy']]);
        $productId = $this->product('Hliníkové pero', 'Pen', 'PEN-1', 96, 'active', [], [$business]);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $productId]);
        (new PriceTiers())->save($variantId, [['min' => 50, 'price' => 90], ['min' => 100, 'price' => 85]]);

        $body = (string) $this->get('p/hlinikove-pero')->response()->getBody();

        // Without VAT in a section for businesses: 0,78 / 0,73 / 0,69
        $this->assertStringContainsString('data-tier-table', $body);
        $this->assertStringContainsString(esc(lang('Shop.tiers.range', [1, 49])), $body);
        $this->assertStringContainsString(esc(lang('Shop.tiers.range', [50, 99])), $body);
        $this->assertStringContainsString(esc(lang('Shop.tiers.from', [100])), $body);
        $this->assertStringContainsString(esc(format_money(73)), $body);
        $this->assertStringContainsString(esc(format_money(69)), $body);
        $this->assertStringContainsString('x-data="productTiers"', $body);

        // A product without tiers has no table
        $this->product('Taška', 'Bag', 'BAG-1', 2460);
        $this->assertStringNotContainsString('data-tier-table', (string) $this->get('p/taska')->response()->getBody());
    }

    public function testVariantsOfOneOptionGetACompactPicker(): void
    {
        $options = new OptionService();
        $colour  = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba']]);
        $green   = $options->createValue($colour, ['code' => 'green'], [Locales::default() => ['name' => 'Zelená']]);
        $blue    = $options->createValue($colour, ['code' => 'blue'], [Locales::default() => ['name' => 'Modrá']]);

        $productId = $this->product('Pero', 'Pen', 'PEN-G', 96);
        $greenId   = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'PEN-G']);
        $blueId    = $this->products->addVariant($productId, ['sku' => 'PEN-B', 'price_gross' => 96, 'track_stock' => 1, 'stock_on_hand' => 0]);
        $this->products->setOptionValues($greenId, [$colour => $green]);
        $this->products->setOptionValues($blueId, [$colour => $blue]);

        $body = (string) $this->get('p/pero')->response()->getBody();

        $this->assertStringContainsString('data-variant-picker', $body);
        $this->assertMatchesRegularExpression('#Farba: <span[^>]*data-picker-chosen>Zelená</span>#', $body);
        // The sold-out colour cannot be chosen
        $this->assertMatchesRegularExpression('#value="' . $blueId . '" data-value="' . preg_quote(esc('Modrá', 'attr'), '#') . '"\s+disabled#', $body);
        // One price for both
        $this->assertSame(1, substr_count($body, esc(format_money(96))));

        // A different price is shown per colour instead
        model(ProductVariantModel::class, false)->update($blueId, ['price_gross' => 120]);
        $body = (string) $this->get('p/pero')->response()->getBody();
        $this->assertStringContainsString(esc(format_money(120)), $body);
        $this->assertSame(1, substr_count($body, esc(format_money(96))));
    }

    public function testValuesWithSwatchesAreColourSquares(): void
    {
        $options = new OptionService();
        $colour  = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Colour']]);
        $sand    = $options->createValue($colour, ['code' => 'sand', 'swatch' => '#c49a6c'], [Locales::default() => ['name' => 'Sand']]);
        $navy    = $options->createValue($colour, ['code' => 'navy', 'swatch' => '#5b3a29'], [Locales::default() => ['name' => 'Navy']]);

        $productId = $this->product('Tote', 'Tote bag', 'TOTE-O', 3490);
        $sandId    = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TOTE-O']);
        $navyId    = $this->products->addVariant($productId, ['sku' => 'TOTE-W', 'price_gross' => 3490, 'track_stock' => 1, 'stock_on_hand' => 0]);
        $this->products->setOptionValues($sandId, [$colour => $sand]);
        $this->products->setOptionValues($navyId, [$colour => $navy]);

        $body = (string) $this->get('p/tote')->response()->getBody();

        // The colour is an SVG fill (no style attribute), the name is for screen readers
        $this->assertSame(2, substr_count($body, 'data-swatch'));
        $this->assertStringContainsString('fill="' . esc('#c49a6c', 'attr') . '"', $body);
        $this->assertMatchesRegularExpression('#<span class="sr-only">Navy</span>#', $body);
        $this->assertStringContainsString('title="' . esc('Navy – ' . lang('Shop.stock.out_of_stock'), 'attr') . '"', $body);

        // One value without a swatch: plain buttons for all
        $olive   = $options->createValue($colour, ['code' => 'olive'], [Locales::default() => ['name' => 'Olive']]);
        $oliveId = $this->products->addVariant($productId, ['sku' => 'TOTE-P', 'price_gross' => 3490, 'track_stock' => 1, 'stock_on_hand' => 3]);
        $this->products->setOptionValues($oliveId, [$colour => $olive]);
        $this->assertStringNotContainsString('data-swatch', (string) $this->get('p/tote')->response()->getBody());
    }

    public function testCardsShowTheBadgeMadeToOrderOrNew(): void
    {
        $this->product('Tote', 'Tote bag', 'TOTE-1', 3490, 'active', ['badge' => 'Bestseller']);
        $plain = $this->product('Lyžica', 'Spoon', 'SPN-1', 990);

        $body = (string) $this->get('/')->response()->getBody();

        // Its own badge; a product added just now is new
        $this->assertMatchesRegularExpression('#data-card-sticker>Bestseller</span>#', $body);
        $this->assertMatchesRegularExpression('#data-card-sticker>' . preg_quote(esc(lang('Shop.card.new')), '#') . '</span>#', $body);

        // An old product is not new any more
        $this->db->table('products')->where('id', $plain)->update(['created_at' => date('Y-m-d H:i:s', strtotime('-60 days'))]);
        $this->assertStringNotContainsString('data-card-sticker>' . esc(lang('Shop.card.new')) . '<', (string) $this->get('/')->response()->getBody());
    }

    public function testASellerWithoutVatShowsOnePriceEverywhere(): void
    {
        $this->sellerIsVatPayer(false);
        $business = $this->categories->create(['is_business' => 1], [Locales::default() => ['name' => 'Pre firmy']]);
        $this->product('Hliníkové pero', 'Pen', 'PEN-1', 96, 'active', [], [$business]);

        $body = (string) $this->get('c/pre-firmy')->response()->getBody();

        $this->assertStringNotContainsString(lang('Shop.price.netNote'), $body);
        $this->assertStringNotContainsString(lang('Shop.price.withVat', [format_money(96)]), $body);
    }

    public function testCategorySortsByPrice(): void
    {
        $category = $this->category('Doplnky', 'Accessories');
        $this->product('Stredný', 'Middle', 'MID-1', 1500, 'active', [], [$category]);
        $this->product('Lacný', 'Cheap', 'CHEAP-1', 500, 'active', [], [$category]);
        $this->product('Drahý', 'Pricey', 'PRICEY-1', 3000, 'active', [], [$category]);

        $ascending = $this->get('c/doplnky?sort=price_asc')->response()->getBody();
        $this->assertLessThan(strpos($ascending, 'Stredný'), strpos($ascending, 'Lacný'));
        $this->assertLessThan(strpos($ascending, 'Drahý'), strpos($ascending, 'Stredný'));

        $descending = $this->get('c/doplnky?sort=price_desc')->response()->getBody();
        $this->assertLessThan(strpos($descending, 'Stredný'), strpos($descending, 'Drahý'));
        $this->assertLessThan(strpos($descending, 'Lacný'), strpos($descending, 'Stredný'));
    }

    public function testCategoryPaginates(): void
    {
        $category = $this->category('Doplnky', 'Accessories');

        for ($i = 1; $i <= 25; $i++) {
            $this->product(sprintf('Produkt %02d', $i), sprintf('Product %02d', $i), 'P-' . $i, 100 * $i, 'active', [], [$category]);
        }

        $first = $this->get('c/doplnky?sort=price_asc');
        $first->assertSee('Produkt 24');
        $first->assertDontSee('Produkt 25');
        $this->assertInBody($first, 'href="' . url_to('shop-category', 'doplnky') . '?sort=price_asc&amp;page=2"');

        $second = $this->get('c/doplnky?sort=price_asc&page=2');
        $second->assertSee('Produkt 25');
        $second->assertDontSee('Produkt 24');
        $this->assertInBody($second, '<link rel="canonical" href="' . url_to('shop-category', 'doplnky') . '?page=2">');
    }

    public function testInactiveCategoryAndItsSubcategoriesAreNotFound(): void
    {
        $hidden = $this->category('Skryté', 'Hidden', null, false);
        $this->category('Pod skrytou', 'Below hidden', $hidden);

        $this->assertNotFound('c/skryte');
        $this->assertNotFound('c/pod-skrytou');
        $this->assertNotFound('c/neexistuje');
    }

    public function testEnglishLocaleResolvesTheEnglishSlug(): void
    {
        $category = $this->category('Doplnky', 'Accessories');
        $this->product('Plátená taška', 'Canvas tote bag', 'TOTE-1', 1590, 'active', [], [$category]);
        $this->product('Len po slovensky', '', 'SK-ONLY', 990, 'active', [], [$category]);

        $this->inEnglish();

        $product = $this->get('p/canvas-tote-bag');
        $product->assertOK();
        $product->assertSee('Canvas tote bag');
        $product->assertSee(format_money(1590, Locales::second()));
        $this->assertInBody($product, '<link rel="canonical" href="' . url_to('shop-product', 'canvas-tote-bag') . '">');

        $categoryPage = $this->get('c/accessories');
        $categoryPage->assertOK();
        $categoryPage->assertSee('Canvas tote bag');
        // Without an English translation the Slovak text and slug are used.
        $categoryPage->assertSee('Len po slovensky');
        $this->get('p/len-po-slovensky')->assertOK();

        // A Slovak link opened in English redirects to the English slug.
        $redirect = $this->get('p/platena-taska');
        $redirect->assertRedirectTo(url_to('shop-product', 'canvas-tote-bag'));
        $this->assertSame(301, $redirect->response()->getStatusCode());
    }

    public function testAFormerProductSlugRedirectsToTheCurrentOne(): void
    {
        $productId = $this->product('Stará taška', 'Old bag', 'BAG-1', 1590);

        $this->products->saveTranslation($productId, Locales::default(), ['name' => 'Stará taška', 'slug' => 'nova-taska']);
        $this->products->saveTranslation($productId, Locales::default(), ['name' => 'Stará taška', 'slug' => 'najnovsia-taska']);
        $this->seeInDatabase('product_slug_redirects', ['product_id' => $productId, 'locale' => Locales::default(), 'slug' => 'stara-taska']);

        // Every former slug goes straight to the current one, no chain.
        foreach (['p/stara-taska', 'p/nova-taska'] as $path) {
            $redirect = $this->get($path);
            $redirect->assertRedirectTo(url_to('shop-product', 'najnovsia-taska'));
            $this->assertSame(301, $redirect->response()->getStatusCode());
        }

        $this->get('p/najnovsia-taska')->assertOK();

        // Taking a former slug back removes its redirect.
        $this->products->saveTranslation($productId, Locales::default(), ['name' => 'Stará taška', 'slug' => 'stara-taska']);
        $this->dontSeeInDatabase('product_slug_redirects', ['locale' => Locales::default(), 'slug' => 'stara-taska']);
        $this->get('p/stara-taska')->assertOK();
        $this->get('p/najnovsia-taska')->assertRedirectTo(url_to('shop-product', 'stara-taska'));
    }

    public function testFormerSlugsArePerLocale(): void
    {
        $productId = $this->product('Taška', 'Tote', 'BAG-1', 1590);
        $this->products->saveTranslation($productId, Locales::second(), ['name' => 'Tote', 'slug' => 'canvas-tote']);

        // The Slovak page never knew "tote".
        $this->assertNotFound('p/tote');

        $this->inEnglish();
        $this->get('p/tote')->assertRedirectTo(url_to('shop-product', 'canvas-tote'));
    }

    public function testAFormerSlugReusedByAnotherProductServesTheLiveOne(): void
    {
        $first = $this->product('Lampa', 'Lamp', 'LAMP-1', 2990);
        $this->products->saveTranslation($first, Locales::default(), ['name' => 'Lampa', 'slug' => 'stolova-lampa']);

        // The former slug is free for another product, which then wins.
        $second = $this->product('Lampa', 'Lamp 2', 'LAMP-2', 3990);
        $this->assertSame('lampa', $this->grabFromDatabase('product_translations', 'slug', ['product_id' => $second, 'locale' => Locales::default()]));
        $this->dontSeeInDatabase('product_slug_redirects', ['locale' => Locales::default(), 'slug' => 'lampa']);

        $page = $this->get('p/lampa');
        $page->assertOK();
        $page->assertSee('LAMP-2');

        // When the second one renames it too, the slug points to it.
        $this->products->saveTranslation($second, Locales::default(), ['name' => 'Lampa', 'slug' => 'stojaca-lampa']);
        $this->get('p/lampa')->assertRedirectTo(url_to('shop-product', 'stojaca-lampa'));
    }

    public function testAFormerSlugOfAHiddenProductOrCategoryIsNotFound(): void
    {
        $productId = $this->product('Taška', '', 'BAG-1', 1590);
        $this->products->saveTranslation($productId, Locales::default(), ['name' => 'Taška', 'slug' => 'platena-taska']);
        $this->db->table('products')->where('id', $productId)->update(['status' => 'draft']);
        $this->assertNotFound('p/taska');

        $this->db->table('products')->where('id', $productId)->update(['status' => 'active', 'deleted_at' => date('Y-m-d H:i:s')]);
        $this->assertNotFound('p/taska');

        $categoryId = $this->category('Doplnky', 'Accessories');
        $this->categories->saveTranslation($categoryId, Locales::default(), ['name' => 'Doplnky', 'slug' => 'bytove-doplnky']);
        $redirect = $this->get('c/doplnky?sort=price_asc');
        $this->assertSame(301, $redirect->response()->getStatusCode());
        $this->assertStringStartsWith(url_to('shop-category', 'bytove-doplnky'), $redirect->response()->getHeaderLine('Location'));

        $this->db->table('categories')->where('id', $categoryId)->update(['is_active' => 0]);
        $this->assertNotFound('c/doplnky');
    }

    public function testFlashMessagesAreShown(): void
    {
        $result = $this->withSession([
            'message' => 'Prihlásený ako <b>admin</b>.',
            'error'   => 'Nemáte oprávnenie.',
            'errors'  => ['email' => 'Neplatný e-mail.'],
        ])->get('/');

        $result->assertOK();
        $this->assertInBody($result, 'Prihlásený ako &lt;b&gt;admin&lt;/b&gt;.');
        $result->assertSee('Nemáte oprávnenie.');
        $result->assertSee('Neplatný e-mail.');
        $this->assertSame(3, substr_count((string) $result->response()->getBody(), 'role="alert"'));
    }

    public function testPageWithItsOwnAlertsGetsNoSecondCopy(): void
    {
        // The sign-in form renders flash messages itself.
        $result = $this->withSession(['error' => 'Nesprávne heslo.'])->get('login');

        $result->assertOK();
        $this->assertSame(1, substr_count((string) $result->response()->getBody(), 'Nesprávne heslo.'));
    }

    public function testNoAlertWithoutFlashMessages(): void
    {
        $this->assertNotInBody($this->get('/'), 'role="alert"');
    }

    /**
     * Serves the following requests in English, the way a locale switch
     * would set it once the controller runs.
     */
    public function testTheDescriptionIsFormattedAndSafe(): void
    {
        $this->product('Tričko Lúka', 'Lúka T-shirt', 'TEE-S', 2490, 'active', [
            'description' => "Ručne **šité** tričko.\n\n- bavlna\n- ľan\n\n<script>alert(1)</script> [zlé](javascript:alert(1))",
        ]);

        $result = $this->get('p/tricko-luka');
        $body   = (string) $result->response()->getBody();

        $this->assertStringContainsString('<div class="rich-text max-w-prose text-lg leading-relaxed text-ink">', $body);
        $this->assertStringContainsString('<strong>šité</strong>', $body);
        $this->assertStringContainsString('<li>bavlna</li>', $body);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $this->assertStringNotContainsString('href="javascript:', $body);
    }

    private function breadcrumbsOf(string $body): string
    {
        return preg_match('#<nav aria-label="' . preg_quote(esc(lang('Shop.breadcrumbs.label'), 'attr'), '#') . '".*?</nav>#s', $body, $match) === 1 ? $match[0] : '';
    }

    private function inEnglish(): void
    {
        $this->toEnglish = static function (): void {
            service('request')->setLocale(Locales::second());
        };

        Events::on('post_controller_constructor', $this->toEnglish);
    }

    /**
     * Searches the raw HTML; assertSee() goes through a DOM that turns
     * every non-ASCII character into an entity.
     */
    private function assertInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringContainsString($needle, (string) $result->response()->getBody());
    }

    private function assertNotInBody(TestResponse $result, string $needle): void
    {
        $this->assertStringNotContainsString($needle, (string) $result->response()->getBody());
    }

    private function assertNotFound(string $path): void
    {
        $notFound = false;

        try {
            $this->get($path);
        } catch (PageNotFoundException) {
            $notFound = true;
        }

        $this->assertTrue($notFound, $path . ' should be a 404.');
    }

    /**
     * @param array<string, string> $skExtra
     * @param list<int>             $categoryIds
     */
    private function product(string $skName, string $enName, string $sku, int $price, string $status = 'active', array $skExtra = [], array $categoryIds = []): int
    {
        $translations = [Locales::default() => ['name' => $skName] + $skExtra];

        if ($enName !== '') {
            $translations[Locales::second()] = ['name' => $enName];
        }

        $productId = $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => $status],
            $translations,
            ['sku' => $sku, 'price_gross' => $price, 'track_stock' => 1, 'stock_on_hand' => 5],
        );

        if ($categoryIds !== []) {
            $this->products->setCategories($productId, $categoryIds);
        }

        return $productId;
    }

    private function category(string $skName, string $enName, ?int $parentId = null, bool $active = true): int
    {
        return $this->categories->create(
            ['parent_id' => $parentId, 'is_active' => $active],
            [Locales::default() => ['name' => $skName], Locales::second() => ['name' => $enName]],
        );
    }
}
