<?php

declare(strict_types=1);

namespace Tests\Unit\Search;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Config\Services;
use IgniterShop\Search\Libraries\DatabaseEngine;
use IgniterShop\Search\Libraries\IndexerRegistry;
use ReflectionProperty;
use stdClass;
use UnexpectedValueException;

/**
 * The engine class and the indexers come from config, so an add-on or an
 * installation can swap the engine and domains register their own
 * indexers.
 *
 * @internal
 */
final class SearchServicesTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testDefaultsNeedNoExternalService(): void
    {
        // Class defaults, not what an installed add-on or a .env sets
        $default = static fn (string $property): mixed => (new ReflectionProperty(SearchConfig::class, $property))->getDefaultValue();

        $this->assertSame(DatabaseEngine::class, $default('engine'));
        $this->assertFalse($default('enabled'));
        $this->assertSame('', $default('apiKey'));
        $this->assertSame('shop_', $default('indexPrefix'));
        $this->assertSame('search', $default('queue'));
    }

    public function testTheConfiguredEngineIsBuilt(): void
    {
        $config         = new SearchConfig();
        $config->engine = DatabaseEngine::class;
        Factories::injectMock('config', SearchConfig::class, $config);

        $this->assertInstanceOf(DatabaseEngine::class, Services::search(false));
    }

    public function testAnEngineThatIsNotASearchEngineIsRefused(): void
    {
        $config         = new SearchConfig();
        $config->engine = stdClass::class; // @phpstan-ignore assign.propertyType
        Factories::injectMock('config', SearchConfig::class, $config);

        $this->expectException(UnexpectedValueException::class);

        Services::search(false);
    }

    public function testCatalogRegistersTheProductIndexerThroughItsRegistrar(): void
    {
        $this->assertContains(ProductIndexer::class, (new SearchConfig())->indexers);
        $this->assertInstanceOf(ProductIndexer::class, (new IndexerRegistry())->get(ProductIndexer::UID));
    }
}
