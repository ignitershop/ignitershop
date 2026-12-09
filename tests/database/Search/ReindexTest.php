<?php

declare(strict_types=1);

namespace Tests\Database\Search;

use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Search\Jobs\ReindexJob;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Search\SearchFixtures;
use Throwable;

/**
 * search:reindex, the ReindexJob and the catalog events that queue it,
 * against a FakeEngine and on the database engine.
 *
 * @internal
 */
final class ReindexTest extends DatabaseTestCase
{
    use SearchFixtures;
    use StreamFilterTrait;

    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        $this->forgetSearch();

        parent::tearDown();
    }

    public function testTheCommandPushesSettingsAndEveryDocument(): void
    {
        $this->product('Tričko', 'TEE-1');
        $this->product('Mikina', 'HOOD-1');
        $fake = $this->useFakeSearch();

        command('search:reindex --index products --fresh');

        $this->assertStringContainsString('shop_products', $this->getStreamFilterBuffer());
        $this->assertSame(['ensureIndex:products', 'clear:products', 'indexDocuments:products'], $fake->calls);
        $this->assertCount(2 * count(config('App')->supportedLocales), $fake->documents['products']);
    }

    public function testTheCommandDoesNothingWhileSearchIsDisabled(): void
    {
        $fake = $this->useFakeSearch(false);

        command('search:reindex');

        $this->assertStringContainsString('disabled', $this->getStreamFilterBuffer());
        $this->assertSame([], $fake->calls);
    }

    public function testTheCommandHasNothingToDoOnTheDatabaseEngine(): void
    {
        $this->useDatabaseSearch();

        command('search:reindex');

        $this->assertStringContainsString('runs on the database', $this->getStreamFilterBuffer());
    }

    public function testTheCommandRejectsAnUnknownIndex(): void
    {
        $fake = $this->useFakeSearch();

        command('search:reindex --index customers');

        $this->assertStringContainsString('Unknown index "customers"', $this->getStreamFilterBuffer());
        $this->assertSame([], $fake->calls);
    }

    public function testTheJobSyncsSomeProducts(): void
    {
        $visible = $this->product('Tričko', 'TEE-1');
        $draft   = $this->product('Koncept', 'DRAFT-1', 'draft');
        $fake    = $this->useFakeSearch();

        (new ReindexJob(['index' => 'products', 'ids' => [$visible, $draft]]))->process();

        $this->assertSame(['ensureIndex:products', 'syncEntities:products'], $fake->calls);
        $this->assertSame([$visible], array_values(array_unique(array_column($fake->documents['products'], 'product_id'))));
    }

    public function testTheJobDoesNothingWhileSearchIsDisabled(): void
    {
        $fake = $this->useFakeSearch(false);

        (new ReindexJob(['index' => 'products']))->process();

        $this->assertSame([], $fake->calls);
    }

    public function testTheJobFailsWhenTheEngineIsDownSoTheQueueRetries(): void
    {
        $this->useFakeSearch()->down();

        $this->expectException(Throwable::class);

        (new ReindexJob(['index' => 'products']))->process();
    }

    public function testAProductChangeQueuesOneJobOnTheSearchQueue(): void
    {
        $this->useFakeSearch();

        $productId = $this->product('Tričko', 'TEE-1');
        // One admin save: the product, a translation and its categories.
        model(ProductModel::class, false)->update($productId, ['position' => 3]);
        $this->products->saveTranslation($productId, Locales::second(), ['name' => 'T-shirt']);
        $this->products->setCategories($productId, []);

        $this->assertSame([['index' => 'products', 'ids' => [$productId]]], $this->queuedSearchJobs());
        $this->assertStringContainsString(ReindexJob::NAME, (string) $this->grabFromDatabase('queue_jobs', 'payload', ['queue' => 'search']));
    }

    public function testACategoryChangeQueuesAFullReindex(): void
    {
        $this->useFakeSearch();

        (new CategoryService())->create(['parent_id' => null], [Locales::default() => ['name' => 'Doplnky']]);

        $this->assertSame([['index' => 'products', 'fresh' => false]], $this->queuedSearchJobs());
    }

    public function testNothingIsQueuedWhileSearchIsDisabled(): void
    {
        $this->useFakeSearch(false);

        $productId = $this->product('Tričko', 'TEE-1');
        $this->products->setCategories($productId, []);

        $this->assertSame([], $this->queuedSearchJobs());
    }

    public function testNothingIsQueuedOnTheDatabaseEngine(): void
    {
        $this->useDatabaseSearch();

        $productId = $this->product('Tričko', 'TEE-1');
        $this->products->setCategories($productId, []);

        $this->assertSame([], $this->queuedSearchJobs());
    }

    private function product(string $name, string $sku, string $status = 'active'): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => $status],
            [Locales::default() => ['name' => $name]],
            ['sku' => $sku, 'price_gross' => 1000, 'track_stock' => 0],
        );
    }
}
