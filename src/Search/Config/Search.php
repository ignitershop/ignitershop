<?php

declare(strict_types=1);

namespace IgniterShop\Search\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Search\Contracts\IndexerInterface;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Libraries\DatabaseEngine;

/**
 * Search behaviour and the connection to a search engine. Every property
 * can be overridden in `.env` as `search.<property>`; the API key is only
 * ever set there, never in the database, the repository or a log.
 *
 * Out of the box the engine is the database (Libraries\DatabaseEngine):
 * no service to run, no index. An engine add-on registers its class in
 * `$engine` from its Registrar; it is used once `search.enabled = true`.
 * Until then nothing calls it, no index jobs are queued and the
 * storefront search runs on the database.
 */
class Search extends BaseConfig
{
    /**
     * Use the registered engine. Off: everything runs on the database.
     */
    public bool $enabled = false;

    /**
     * The search engine. Swap it for another implementation of the
     * interface (an engine add-on, a decorator) without forking.
     *
     * @var class-string<SearchEngineInterface>
     */
    public string $engine = DatabaseEngine::class;

    /**
     * The engine's base URL; an engine add-on sets its own default.
     */
    public string $host = '';

    /**
     * The engine's API key. Empty for a local instance without one.
     * Server-side only.
     */
    public string $apiKey = '';

    /**
     * Prepended to every index uid, so several apps or environments can
     * share one engine. The shop only ever touches indexes with this
     * prefix.
     */
    public string $indexPrefix = 'shop_';

    /**
     * Shortest query that is searched.
     */
    public int $minQueryLength = 2;

    /**
     * Hits in the live results under the header search field.
     */
    public int $suggestLimit = 6;

    /**
     * Searches (the results page and the live results, which are asked for
     * as the visitor types) one IP address may make per minute.
     */
    public int $requestsPerMinute = 120;

    /**
     * Documents per request when (re)indexing.
     */
    public int $batchSize = 500;

    /**
     * Seconds. A storefront request must never hang on the search engine.
     */
    public float $connectTimeout = 1.0;

    public float $timeout = 3.0;

    /**
     * After a failed call the shop stays on the database for this many
     * seconds instead of waiting for a timeout on every page.
     */
    public int $unavailableFor = 30;

    /**
     * Queue of the index jobs (`php spark queue:work search`).
     */
    public string $queue = 'search';

    /**
     * Registered indexers, one per searchable entity type. Domains add
     * theirs from their own Registrar (`Search()` returning `indexers`), so
     * this domain knows nothing about products. Missing classes (an add-on
     * that is gone) are skipped by the IndexerRegistry.
     *
     * @var list<class-string<IndexerInterface>>
     */
    public array $indexers = [];
}
