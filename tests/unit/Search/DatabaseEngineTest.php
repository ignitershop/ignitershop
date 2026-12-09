<?php

declare(strict_types=1);

namespace Tests\Unit\Search;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Data\SearchQuery;
use IgniterShop\Search\Libraries\DatabaseEngine;

/**
 * The default engine keeps no index and leaves every search to the
 * database, even with search enabled.
 *
 * @internal
 */
final class DatabaseEngineTest extends CIUnitTestCase
{
    public function testItKeepsNoIndexAndAnswersNoSearch(): void
    {
        $config          = new SearchConfig();
        $config->enabled = true;
        $engine          = new DatabaseEngine($config);
        $indexer         = new ProductIndexer();

        $this->assertFalse($engine->isEnabled());
        $this->assertFalse($engine->isAvailable());
        $this->assertTrue($engine->isReachable());
        $this->assertNull($engine->search('products', new SearchQuery(text: 'tričko')));
        $this->assertSame(0, $engine->indexDocuments($indexer));
        $this->assertSame(0, $engine->syncEntities($indexer, [1]));
        $this->assertSame('shop_products', $engine->prefixedUid('products'));
        $this->assertSame($config, $engine->config());
    }
}
