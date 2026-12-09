<?php

declare(strict_types=1);

namespace Tests\Feature\Feeds;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Data\FeedRun;
use IgniterShop\Feeds\Drivers\GoogleMerchantFeed;
use IgniterShop\Feeds\Libraries\FeedGenerator;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use SimpleXMLElement;

/**
 * @internal
 */
final class FeedsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;

    /**
     * @var array<string, array{class: class-string, enabled: bool, token: string}>
     */
    private array $feeds;

    private string $cachePath;
    private string $tempPath;

    protected function setUp(): void
    {
        parent::setUp();

        $config          = config(Feeds::class);
        $this->feeds     = $config->feeds;
        $this->cachePath = $config->cachePath;
        $this->tempPath  = WRITEPATH . 'tests-feeds/' . bin2hex(random_bytes(6)) . '/';

        $config->cachePath = $this->tempPath;
        $config->feeds     = [
            'google'  => ['class' => GoogleMerchantFeed::class, 'enabled' => true, 'token' => ''],
            'paused'  => ['class' => GoogleMerchantFeed::class, 'enabled' => false, 'token' => ''],
            'private' => ['class' => GoogleMerchantFeed::class, 'enabled' => true, 'token' => 'secret-token'],
        ];

        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $category   = (new CategoryService())->create(['parent_id' => null, 'is_active' => true], [Locales::default() => ['name' => 'Tašky']]);
        $products   = new ProductService();
        $productId  = $products->create(
            ['tax_class_id' => $taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Taška & spol.']],
            ['sku' => 'TOTE-1', 'price_gross' => 1590, 'track_stock' => 1, 'stock_on_hand' => 5],
        );
        $products->setCategories($productId, [$category]);
        $this->db->table('product_images')->insert(['product_id' => $productId, 'path' => 'ab/abcdef', 'width' => 1600, 'height' => 1200, 'has_webp' => 0, 'position' => 0]);
    }

    protected function tearDown(): void
    {
        $config            = config(Feeds::class);
        $config->feeds     = $this->feeds;
        $config->cachePath = $this->cachePath;

        foreach (glob($this->tempPath . '*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->tempPath)) {
            rmdir($this->tempPath);
        }

        parent::tearDown();
    }

    public function testAnEnabledFeedIsServedAsXml(): void
    {
        $result = $this->get('feeds/google.xml');

        $result->assertOK();
        $this->assertSame('application/xml; charset=UTF-8', $result->response()->getHeaderLine('Content-Type'));
        $this->assertNotSame('', $result->response()->getHeaderLine('Last-Modified'));

        $document = simplexml_load_string((string) $result->response()->getBody());
        $this->assertInstanceOf(SimpleXMLElement::class, $document);
        $this->assertSame('Taška & spol.', (string) $document->channel->item[0]->children(GoogleMerchantFeed::NAMESPACE)->title);
        $this->assertFileExists($this->tempPath . 'google.xml');
        // No session for a crawler
        $this->assertSame('', $result->response()->getHeaderLine('Set-Cookie'));
    }

    public function testAFreshFileIsServedFromTheCache(): void
    {
        $generator = new FeedGenerator();
        $generator->generate('google');
        file_put_contents($this->tempPath . 'google.xml', '<?xml version="1.0"?><rss version="2.0"><channel><title>cached</title></channel></rss>');

        $this->assertStringContainsString('<title>cached</title>', (string) $this->get('feeds/google.xml')->response()->getBody());

        // Older than the max age: generated again
        touch($this->tempPath . 'google.xml', time() - config(Feeds::class)->maxAge - 10);

        $this->assertStringNotContainsString('<title>cached</title>', (string) $this->get('feeds/google.xml')->response()->getBody());
    }

    public function testNotModifiedSinceTheLastGeneration(): void
    {
        (new FeedGenerator())->generate('google');
        $modified = (int) filemtime($this->tempPath . 'google.xml');

        $result = $this->withHeaders(['If-Modified-Since' => gmdate('D, d M Y H:i:s', $modified) . ' GMT'])->get('feeds/google.xml');

        $result->assertStatus(304);
        $this->assertSame('', (string) $result->response()->getBody());
    }

    public function testDisabledAndUnknownFeedsAreNotFound(): void
    {
        $this->assertNotFound('feeds/paused.xml');
        $this->assertNotFound('feeds/unknown.xml');
        $this->assertFileDoesNotExist($this->tempPath . 'paused.xml');
    }

    public function testATokenIsRequiredWhenSet(): void
    {
        $this->assertNotFound('feeds/private.xml');
        $this->assertNotFound('feeds/private.xml', ['token' => 'wrong']);
        $this->assertNotFound('feeds/private.xml', ['token' => ['secret-token']]);

        $result = $this->get('feeds/private.xml', ['token' => 'secret-token']);
        $result->assertOK();
        $this->assertStringContainsString('<rss', (string) $result->response()->getBody());
    }

    public function testTheAdminListNeedsTheSettingsPermission(): void
    {
        $this->actingAs($this->admin())->get('admin/feeds')->assertRedirect();
        $this->postAs($this->admin(), 'admin/feeds/google/regenerate')->assertRedirect();
        $this->assertFileDoesNotExist($this->tempPath . 'google.xml');
    }

    public function testTheAdminListsTheFeedsAndRegeneratesOne(): void
    {
        $superadmin = $this->userInGroup('superadmin');
        $list       = $this->actingAs($superadmin)->get('admin/feeds');

        $list->assertOK();
        $list->assertSee('Google Merchant Center');
        $list->assertSee(site_url('feeds/google.xml'));
        $list->assertSee(site_url('feeds/private.xml') . '?token=secret-token');
        $list->assertSee(lang('Feeds.admin.never'));

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($superadmin, 'admin/feeds/google/regenerate');

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('<tbody id="feed-google">', $body);
        $this->assertStringContainsString(lang('Feeds.admin.regenerated', ['Google Merchant Center', 1]), $body);
        $this->assertFileExists($this->tempPath . 'google.xml');
        $this->assertFileExists($this->tempPath . 'google.xml.json');
    }

    public function testSkippedVariantsAreShownAsWarnings(): void
    {
        $this->db->table('product_images')->emptyTable();
        (new FeedGenerator())->generate('google');

        $list = $this->actingAs($this->userInGroup('superadmin'))->get('admin/feeds');

        $list->assertSee(lang('Feeds.admin.warnings'));
        $list->assertSee(lang('Feeds.admin.reasons.no_image', [1]));
        $list->assertSee('TOTE-1');
    }

    public function testTheCommandGeneratesEveryEnabledFeed(): void
    {
        command('feeds:generate');

        $this->assertFileExists($this->tempPath . 'google.xml');
        $this->assertFileExists($this->tempPath . 'private.xml');
        $this->assertFileDoesNotExist($this->tempPath . 'paused.xml');

        $run = (new FeedGenerator())->lastRun('private');
        $this->assertInstanceOf(FeedRun::class, $run);
        $this->assertSame(1, $run->items);
        $this->assertSame([], $run->skipped);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function assertNotFound(string $uri, array $query = []): void
    {
        $found = true;

        try {
            $this->get($uri, $query);
        } catch (PageNotFoundException) {
            $found = false;
        }

        $this->assertFalse($found, $uri . ' was found.');
    }
}
