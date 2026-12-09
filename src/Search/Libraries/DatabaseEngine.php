<?php

declare(strict_types=1);

namespace IgniterShop\Search\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Contracts\IndexerInterface;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Data\SearchQuery;
use IgniterShop\Search\Data\SearchResponse;
use Override;

/**
 * The default engine: no external service and no index. The database is
 * the index, so there is nothing to keep up to date, and search() answers
 * null: each searching domain runs its own query on its tables (the
 * storefront: names, short descriptions and SKUs, see Shop's
 * ProductSearch).
 */
class DatabaseEngine implements SearchEngineInterface
{
    private readonly SearchConfig $config;

    public function __construct(?SearchConfig $config = null)
    {
        $this->config = $config ?? config(SearchConfig::class);
    }

    #[Override]
    public function config(): SearchConfig
    {
        return $this->config;
    }

    #[Override]
    public function isEnabled(): bool
    {
        return false;
    }

    #[Override]
    public function isAvailable(): bool
    {
        return false;
    }

    #[Override]
    public function host(): string
    {
        return 'database';
    }

    #[Override]
    public function prefixedUid(string $uid): string
    {
        return $this->config->indexPrefix . $uid;
    }

    #[Override]
    public function isReachable(): bool
    {
        return true;
    }

    #[Override]
    public function ensureIndex(IndexerInterface $indexer): void
    {
    }

    #[Override]
    public function indexDocuments(IndexerInterface $indexer, ?Time $since = null): int
    {
        return 0;
    }

    #[Override]
    public function syncEntities(IndexerInterface $indexer, array $entityIds): int
    {
        return 0;
    }

    #[Override]
    public function clear(IndexerInterface $indexer): void
    {
    }

    #[Override]
    public function search(string $uid, SearchQuery $query): ?SearchResponse
    {
        return null;
    }
}
