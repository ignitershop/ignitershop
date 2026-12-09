<?php

declare(strict_types=1);

namespace IgniterShop\Search\Contracts;

use CodeIgniter\I18n\Time;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Data\SearchQuery;
use IgniterShop\Search\Data\SearchResponse;

/**
 * What the shop needs from a search engine: keep the indexes of the
 * registered Indexers up to date and search one of them.
 *
 * `Config\Search::$engine` names the class. The default,
 * Libraries\DatabaseEngine, keeps no index: every search answers from the
 * database. A search engine add-on registers an engine
 * that adds relevance, typo tolerance, highlights and facet counts.
 *
 * Implementations must only ever touch indexes under the configured
 * prefix, and search() must not throw: it returns null so the caller
 * answers from the database.
 */
interface SearchEngineInterface
{
    public function config(): SearchConfig;

    /**
     * Whether the engine keeps indexes: index jobs are queued and
     * `search:reindex` runs only then.
     */
    public function isEnabled(): bool;

    /**
     * Enabled, and not known to be down.
     */
    public function isAvailable(): bool;

    /**
     * The engine's address, for messages.
     */
    public function host(): string;

    /**
     * The index uid with the configured prefix.
     */
    public function prefixedUid(string $uid): string;

    public function isReachable(): bool;

    /**
     * Creates the indexer's index if missing and pushes its settings.
     */
    public function ensureIndex(IndexerInterface $indexer): void;

    /**
     * (Re)indexes every document the indexer yields.
     *
     * @return int documents pushed
     */
    public function indexDocuments(IndexerInterface $indexer, ?Time $since = null): int;

    /**
     * Brings some entities up to date, deleting documents they no longer have.
     *
     * @param list<int> $entityIds
     *
     * @return int documents pushed
     */
    public function syncEntities(IndexerInterface $indexer, array $entityIds): int;

    /**
     * Deletes every document of the indexer's own index.
     */
    public function clear(IndexerInterface $indexer): void;

    /**
     * Searches one index (uid without the prefix); null when disabled,
     * down or failing, and the caller answers from the database.
     */
    public function search(string $uid, SearchQuery $query): ?SearchResponse;
}
