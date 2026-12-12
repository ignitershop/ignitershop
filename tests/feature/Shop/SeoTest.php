<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Checkout\Config\Checkout;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Libraries\Sitemap;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use SimpleXMLElement;
use Tests\Support\Shop\ExtraSitemapProvider;

/**
 * @internal
 */
final class SeoTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private CategoryService $categories;
    private int $taxClassId;

    /**
     * @var list<class-string<SitemapProviderInterface>>
     */
    private array $providers;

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
        $this->providers  = config(Shop::class)->sitemapProviders;
        (new Sitemap())->forget();
    }

    protected function tearDown(): void
    {
        config(Shop::class)->sitemapProviders = $this->providers;
        (new Sitemap())->forget();

        if ($this->toEnglish instanceof Closure) {
            Events::removeListener('post_controller_constructor', $this->toEnglish);
        }

        Time::setTestNow();

        parent::tearDown();
    }

    public function testSitemapListsHomeAndActiveItemsOnly(): void
    {
        // A shop in one language
        setting('Languages.enabled', []);

        Time::setTestNow('2026-10-01 12:00:00');
        $accessories = $this->category('Doplnky', 'Accessories');
        $this->category('Skryté', 'Hidden', null, false);
        $this->product('Taška', 'Tote bag', 'TOTE-1', 1590, 'active', [$accessories]);
        $this->product('Návrh', 'Draft', 'DRAFT-1', 990, 'draft');
        $this->product('Archív', 'Archived', 'ARCH-1', 990, 'archived');

        $result = $this->get('sitemap.xml');

        $result->assertOK();
        $this->assertStringStartsWith('application/xml', $result->response()->getHeaderLine('Content-Type'));

        $xml  = $this->parse($result);
        $locs = $this->locs($xml);

        // Installed packages may add their pages after these
        $this->assertSame([url_to('home'), url_to('shop-category', 'doplnky'), url_to('shop-product', 'taska')], array_slice($locs, 0, 3));
        $this->assertSame('2026-10-01T12:00:00+02:00', (string) $xml->url[2]->lastmod);
        // Only the default locale has URLs, so there are no alternates.
        $this->assertCount(0, $xml->url[2]->children('http://www.w3.org/1999/xhtml'));
    }

    public function testAnEmptyCategoryIsNotIndexed(): void
    {
        $accessories = $this->category('Doplnky', 'Accessories');
        $hats        = $this->category('Čiapky', 'Hats', $accessories);
        $this->category('Rukavice', 'Gloves');
        $this->product('Šiltovka', 'Cap', 'CAP-1', 1790, 'active', [$hats]);

        // Out of the sitemap; a parent counts with its subcategories' products
        $locs = $this->locs($this->parse($this->get('sitemap.xml')));
        $this->assertContains(url_to('shop-category', 'doplnky'), $locs);
        $this->assertContains(url_to('shop-category', 'doplnky/ciapky'), $locs);
        $this->assertNotContains(url_to('shop-category', 'rukavice'), $locs);

        $empty = (string) $this->get('c/rukavice')->response()->getBody();
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $empty);
        $this->assertStringContainsString(lang('Shop.category.emptyHint'), $empty);

        // A filter that matches nothing is not an empty category
        $filtered = (string) $this->get('c/ciapky?price_min=999')->response()->getBody();
        $this->assertStringNotContainsString('noindex', $filtered);
        $this->assertStringNotContainsString('noindex', (string) $this->get('c/doplnky')->response()->getBody());
    }

    public function testSitemapListsEachLocaleWithItsOwnSlug(): void
    {
        $this->withEnglishUrls();
        $this->product('Taška', 'Tote bag', 'TOTE-1', 1590);
        $this->product('Len po slovensky', '', 'SK-ONLY', 990);

        $xml  = $this->parse($this->get('sitemap.xml'));
        $locs = $this->locs($xml);

        $this->assertContains(site_url(Locales::second() . '/'), $locs);
        $this->assertContains(url_to('shop-product', 'taska'), $locs);
        $this->assertContains(site_url(Locales::second() . '/p/tote-bag'), $locs);
        $this->assertContains(url_to('shop-product', 'len-po-slovensky'), $locs);
        $this->assertNotContains(site_url(Locales::second() . '/p/len-po-slovensky'), $locs);

        $index = array_search(url_to('shop-product', 'taska'), $locs, true);
        $this->assertIsInt($index);
        $links = [];

        foreach ($xml->url[$index]->children('http://www.w3.org/1999/xhtml')->link as $link) {
            $attributes                              = $link->attributes();
            $links[(string) $attributes['hreflang']] = (string) $attributes['href'];
        }

        $this->assertSame([Locales::default() => url_to('shop-product', 'taska'), Locales::second() => site_url(Locales::second() . '/p/tote-bag')], $links);
    }

    public function testSitemapIsCached(): void
    {
        $this->parse($this->get('sitemap.xml'));
        $this->product('Nový', 'New', 'NEW-1', 990);

        $this->assertNotContains(url_to('shop-product', 'novy'), $this->locs($this->parse($this->get('sitemap.xml'))));

        (new Sitemap())->forget();
        $this->assertContains(url_to('shop-product', 'novy'), $this->locs($this->parse($this->get('sitemap.xml'))));
    }

    public function testOtherModulesAddSitemapProviders(): void
    {
        config(Shop::class)->sitemapProviders[] = ExtraSitemapProvider::class;

        $locs = $this->locs($this->parse($this->get('sitemap.xml')));

        $this->assertContains(site_url('page/terms?a=1&b=2'), $locs);
    }

    public function testRobotsDisallowsPrivatePathsAndPointsToTheSitemap(): void
    {
        $result = $this->get('robots.txt');

        $result->assertOK();
        $this->assertStringStartsWith('text/plain', $result->response()->getHeaderLine('Content-Type'));

        $body = (string) $result->response()->getBody();
        $this->assertStringStartsWith("User-agent: *\n", $body);

        // Only what a crawler has no use for is forbidden; the other private pages
        // stay crawlable so that their noindex header is seen
        $this->assertStringContainsString("\nDisallow: /admin\n", $body);

        foreach (['/cart', '/checkout', '/login', '/account', '/orders', '/' . Locales::second() . '/admin'] as $path) {
            $this->assertStringNotContainsString("\nDisallow: " . $path . "\n", $body);
        }

        $this->assertStringContainsString("\nSitemap: " . url_to('sitemap') . "\n", $body);
        $this->assertStringStartsWith('https://', url_to('sitemap'));
        $this->assertFileDoesNotExist(FCPATH . 'robots.txt');
    }

    public function testProductPageHasJsonLdAndOpenGraph(): void
    {
        // A shop in one language
        setting('Languages.enabled', []);

        $productId = $this->product('Tričko Lúka', 'Lúka T-shirt', 'TEE-S', 2490, 'active', [], ['description' => "Bavlna.\nRučne šité."]);
        $this->products->addVariant($productId, ['sku' => 'TEE-M', 'price_gross' => 2690, 'track_stock' => 1, 'stock_on_hand' => 0]);
        $url = url_to('shop-product', 'tricko-luka');

        $result = $this->get('p/tricko-luka');
        $body   = (string) $result->response()->getBody();

        $data = $this->jsonLd($body);
        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Product', $data['@type']);
        $this->assertSame('Tričko Lúka', $data['name']);
        // The Markdown description as plain text, on one line
        $this->assertSame('Bavlna. Ručne šité.', $data['description']);
        $this->assertSame($url, $data['url']);
        $this->assertArrayNotHasKey('sku', $data);
        $this->assertSame([
            ['@type' => 'Offer', 'sku' => 'TEE-S', 'price' => '24.90', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock', 'itemCondition' => 'https://schema.org/NewCondition', 'url' => $url],
            ['@type' => 'Offer', 'sku' => 'TEE-M', 'price' => '26.90', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/OutOfStock', 'itemCondition' => 'https://schema.org/NewCondition', 'url' => $url],
        ], $data['offers']);

        $this->assertStringContainsString('<meta property="og:type" content="product">', $body);
        $this->assertStringContainsString('<meta property="og:title" content="Tričko Lúka">', $body);
        $this->assertStringContainsString('<meta property="og:url" content="' . $url . '">', $body);
        $this->assertStringContainsString('<meta property="og:locale" content="' . lang('Shop.meta.ogLocale', [], Locales::default()) . '">', $body);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $body);
        // One language: no hreflang.
        $this->assertStringNotContainsString('hreflang', $body);
    }

    public function testSpecsAndGtinShowOnThePageAndInJsonLd(): void
    {
        $productId = $this->product('Pero', 'Pen', 'PEN-1', 96, 'active', [], ['specs' => "Materiál: hliník\nRučná práca"]);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['product_id' => $productId]);
        $this->db->table('product_variants')->where('id', $variantId)->update(['gtin' => '5996425916680']);

        $body = (string) $this->get('p/pero')->response()->getBody();

        $this->assertStringContainsString('data-product-specs', $body);
        $this->assertMatchesRegularExpression('#<dt[^>]*>Materiál:</dt>\s*<dd>hliník</dd>#', $body);
        // A note without a name has no term
        $this->assertMatchesRegularExpression('#<div class="flex gap-2">\s*<dd>Ručná práca</dd>#', $body);

        $data = $this->jsonLd($body);
        $this->assertSame('5996425916680', $data['gtin']);
        $this->assertSame('5996425916680', $data['offers'][0]['gtin']);
        // A note without a name is no property
        $this->assertSame([['@type' => 'PropertyValue', 'name' => 'Materiál', 'value' => 'hliník']], $data['additionalProperty']);

        // Without specs no table
        $this->product('Taška', 'Bag', 'BAG-1', 2460);
        $this->assertStringNotContainsString('data-product-specs', (string) $this->get('p/taska')->response()->getBody());
    }

    public function testMadeToMeasureProductIsAnnouncedAsNotReturnable(): void
    {
        setting('Seller.countryCode', 'sk');
        $productId = $this->product('Pero na mieru', 'Custom pen', 'PEN-M', 96);
        $this->product('Obycajne pero', 'Plain pen', 'PEN-P', 96);
        $this->db->table('products')->where('id', $productId)->update(['is_made_to_measure' => 1]);

        $made  = $this->jsonLd((string) $this->get('p/pero-na-mieru')->response()->getBody());
        $plain = $this->jsonLd((string) $this->get('p/obycajne-pero')->response()->getBody());

        $this->assertSame(
            ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => 'SK', 'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'],
            $made['offers'][0]['hasMerchantReturnPolicy'],
        );
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $plain['offers'][0]);

        // Google needs the country: without a seller country nothing is sent
        setting('Seller.countryCode', '');
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $this->jsonLd((string) $this->get('p/pero-na-mieru')->response()->getBody())['offers'][0]);
    }

    public function testShippingDetailsReachTheProductJsonLd(): void
    {
        $this->seed(ShippingMethodSeeder::class);
        setting('Seller.countryCode', 'sk');
        setting('Orders.shipWithinWorkingDays', 2);
        $this->product('Drahe pero', 'Pricey pen', 'PEN-D', 6500);
        $this->product('Lacne pero', 'Cheap pen', 'PEN-C', 2490);

        $cheap  = $this->jsonLd((string) $this->get('p/lacne-pero')->response()->getBody())['offers'][0]['shippingDetails'];
        $pricey = $this->jsonLd((string) $this->get('p/drahe-pero')->response()->getBody())['offers'][0]['shippingDetails'];

        $this->assertSame('OfferShippingDetails', $cheap[0]['@type']);
        $this->assertSame('4.90', $cheap[0]['shippingRate']['value']);
        $this->assertSame('EUR', $cheap[0]['shippingRate']['currency']);
        $this->assertSame([['@type' => 'DefinedRegion', 'addressCountry' => 'SK']], $cheap[0]['shippingDestination']);
        $this->assertSame(['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY'], $cheap[0]['deliveryTime']['handlingTime']);
        $this->assertSame('0.00', $pricey[0]['shippingRate']['value']);

        // No dispatch time stated: the rate stays, the delivery time goes
        setting('Orders.shipWithinWorkingDays', null);
        $this->assertArrayNotHasKey('deliveryTime', $this->jsonLd((string) $this->get('p/lacne-pero')->response()->getBody())['offers'][0]['shippingDetails'][0]);
    }

    public function testShippingDetailsLeaveOutCountriesTheCheckoutDoesNotOffer(): void
    {
        $this->seed(ShippingMethodSeeder::class);
        setting('Seller.countryCode', 'sk');
        $this->product('Lacne pero', 'Cheap pen', 'PEN-C', 2490);

        $config            = config(Checkout::class);
        $before            = $config->countries;
        $config->countries = ['CZ'];

        try {
            $this->assertArrayNotHasKey('shippingDetails', $this->jsonLd((string) $this->get('p/lacne-pero')->response()->getBody())['offers'][0]);
        } finally {
            $config->countries = $before;
        }

        // Without a seller country every country is offered, so the method's own list stands
        setting('Seller.countryCode', '');
        $this->assertArrayHasKey('shippingDetails', $this->jsonLd((string) $this->get('p/lacne-pero')->response()->getBody())['offers'][0]);
    }

    public function testJsonLdCannotBreakOutOfItsScript(): void
    {
        $this->product('Zlé </script><script>alert(1)</script> meno', 'Bad', 'BAD-1', 990);

        $body = (string) $this->get('p/zle-script-script-alert-1-script-meno')->response()->getBody();

        // The product and its breadcrumbs, neither broken out of
        $this->assertSame(2, substr_count($body, '<script type="application/ld+json">'));
        $this->assertStringNotContainsString('<script>alert(1)', $body);
        $this->assertSame('Zlé </script><script>alert(1)</script> meno', $this->jsonLd($body)['name']);
    }

    public function testSingleVariantProductCarriesItsSku(): void
    {
        $this->product('Hrnček', 'Mug', 'MUG-1', 1290);

        $data = $this->jsonLd((string) $this->get('p/hrncek')->response()->getBody());

        $this->assertSame('MUG-1', $data['sku']);
    }

    public function testHomeAndCategoryHaveOpenGraph(): void
    {
        $this->category('Doplnky', 'Accessories');

        $home = (string) $this->get('/')->response()->getBody();
        $this->assertStringContainsString('<meta property="og:type" content="website">', $home);
        $this->assertStringContainsString('<meta property="og:url" content="' . url_to('home') . '">', $home);

        $category = (string) $this->get('c/doplnky')->response()->getBody();
        $this->assertStringContainsString('<meta property="og:title" content="Doplnky">', $category);
        $this->assertStringContainsString('<meta property="og:url" content="' . url_to('shop-category', 'doplnky') . '">', $category);
    }

    public function testHreflangLinksOnlyWhereTheOtherLocaleHasASlug(): void
    {
        $this->withEnglishUrls();
        $this->category('Doplnky', 'Accessories');
        $this->product('Taška', 'Tote bag', 'TOTE-1', 1590);
        $this->product('Len po slovensky', '', 'SK-ONLY', 990);

        $product = (string) $this->get('p/taska')->response()->getBody();
        $this->assertStringContainsString('<link rel="alternate" hreflang="' . Locales::default() . '" href="' . url_to('shop-product', 'taska') . '">', $product);
        $this->assertStringContainsString('<link rel="alternate" hreflang="' . Locales::second() . '" href="' . site_url(Locales::second() . '/p/tote-bag') . '">', $product);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="' . url_to('shop-product', 'taska') . '">', $product);

        $category = (string) $this->get('c/doplnky')->response()->getBody();
        $this->assertStringContainsString('hreflang="' . Locales::second() . '" href="' . site_url(Locales::second() . '/c/accessories') . '"', $category);

        $home = (string) $this->get('/')->response()->getBody();
        $this->assertStringContainsString('hreflang="' . Locales::second() . '" href="' . site_url(Locales::second() . '/') . '"', $home);

        // No alternate links (the language switcher still offers the English home page)
        $this->assertStringNotContainsString('<link rel="alternate" hreflang', (string) $this->get('p/len-po-slovensky')->response()->getBody());

        $this->inEnglish();
        $this->assertStringContainsString('<meta property="og:locale" content="' . lang('Shop.meta.ogLocale', [], Locales::second()) . '">', (string) $this->get('p/tote-bag')->response()->getBody());
    }

    private function withEnglishUrls(): void
    {
        // English is switched on, so it has its own URLs under /en/
        setting('Languages.enabled', [Locales::second()]);
    }

    private function inEnglish(): void
    {
        $this->toEnglish = static function (): void {
            service('request')->setLocale(Locales::second());
        };

        Events::on('post_controller_constructor', $this->toEnglish);
    }

    private function parse(TestResponse $result): SimpleXMLElement
    {
        $xml = simplexml_load_string((string) $result->response()->getBody());

        $this->assertInstanceOf(SimpleXMLElement::class, $xml);
        $this->assertSame('urlset', $xml->getName());
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getNamespaces()['']);

        return $xml;
    }

    /**
     * @return list<string>
     */
    private function locs(SimpleXMLElement $xml): array
    {
        $locs = [];

        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }

        return $locs;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(string $body): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $body, $match));
        $data = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * @param list<int>             $categoryIds
     * @param array<string, string> $skExtra
     */
    private function product(string $skName, string $enName, string $sku, int $price, string $status = 'active', array $categoryIds = [], array $skExtra = []): int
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
