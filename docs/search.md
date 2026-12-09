# Search

The `Search` domain is the storefront search's extension point. Out of the box the shop searches the database: no service to run and no index to build. A search engine plugs in behind `SearchEngineInterface` and adds relevance, typo tolerance, highlights and facet counts; the add-on [`ignitershop/meilisearch`](meilisearch.md) is one. The `Catalog` domain describes products for an engine's index, and the `Shop` domain uses the engine, when there is one, for the storefront search and the category filters. When the engine is off or down, the storefront falls back to the database, so the shop never depends on it.

## How it works

- **The engine** (`IgniterShop\Search\Contracts\SearchEngineInterface`, the class in `search.engine`) keeps indexes up to date and searches them. A search is engine-neutral: a `Data\SearchQuery` (text, `Data\SearchFilter`s, facets, sort, page, attributes to retrieve, highlight and crop) comes back as a `Data\SearchResponse` (hits with their highlighted attributes, total, facet counts and ranges) or as null, and then the caller answers from the database. Every index uid gets `search.indexPrefix`, and an engine never touches an index outside it.
- **The default engine** (`Libraries\DatabaseEngine`) keeps no index: it answers every search with null and its index methods do nothing.
- **Storefront on the database:** `search?q=` matches the names and short descriptions of the locale and the default locale, and the SKUs (`LIKE`, no relevance: the chosen sort decides the order), with pagination; the header field shows live results (htmx, `search/suggest`). Category pages filter by option values, price and stock from the database; without an engine the filter values come without counts.
- **Storefront with an engine:** the engine finds and ranks the products and counts the facets (category, option values, price range, in stock); the cards always come from the database, so prices and stock are never stale. Highlights are requested with private marker characters; the text is escaped first and only then are the markers turned into `<mark>` (`Libraries\Highlight`), so no HTML from the index ever reaches the page.
- **An Indexer** (`IgniterShop\Search\Contracts\IndexerInterface`) describes one entity type for an engine: its index uid, primary key, searchable, filterable, sortable and exact attributes, and the documents (all, changed since a time, or for some entity ids). **Products** (`IgniterShop\Catalog\Libraries\ProductIndexer`): one document per active, not deleted product and locale, with the name, descriptions, SKUs, category names, paths and ids, option values and ids, min/max price in cents, in stock, made to measure, created at, main image and slug; no typos on SKUs.
- **Keeping indexes fresh:** Catalog models fire `catalog.productChanged`, `catalog.categoryChanged` and `catalog.optionChanged` after every write; placed and cancelled orders count too (stock). The listeners queue a `search-reindex` job on the `search` queue (`IndexQueue`, one job per payload and request), but only while the engine keeps an index (`isEnabled()`); on the database nothing is queued. A nightly `search:reindex` catches anything the events miss.

## Configuration

`IgniterShop\Search\Config\Search`, every property overridable in `.env` as `search.<property>`:

| Key | Default | Meaning |
|---|---|---|
| `search.enabled` | `false` | Use the registered engine. Off: nothing calls it, no jobs are queued, the storefront uses the database |
| `search.engine` | `Libraries\DatabaseEngine` | The engine class; an engine add-on sets its own from its Registrar |
| `search.host` | empty | The engine's URL; an engine add-on sets its default |
| `search.apiKey` | empty | The engine's key. Only ever in `.env` |
| `search.indexPrefix` | `shop_` | Prefix of every index uid; set one per installation and environment |
| `search.minQueryLength` | `2` | Shorter queries are not searched |
| `search.suggestLimit` | `6` | Live results under the header field |
| `search.requestsPerMinute` | `120` | Searches (results page and live results together) per IP address; more get 429 |
| `search.batchSize` | `500` | Documents per indexing request |
| `search.connectTimeout`, `search.timeout` | `1.0`, `3.0` | Seconds |
| `search.unavailableFor` | `30` | Seconds on the database after a failure |
| `search.queue` | `search` | Queue of the index jobs |

In production give the shop an API key limited to the indexes of its prefix (`<prefix>*`) rather than the master key.

## Running it

Only with an engine; on the database `search:reindex` stops with a message and the queue stays empty.

```sh
php spark search:reindex                  # create indexes, push settings and every document
php spark search:reindex --index products # one index
php spark search:reindex --since "-1 hour"
php spark search:reindex --fresh          # delete the index's documents first
php spark queue:work search               # the worker for the index jobs
```

The nightly reindex is in `IgniterShop\Core\Libraries\Schedule`.

## Extension points

- **A search engine:** implement `SearchEngineInterface` (its constructor gets the `Config\Search`), translate `SearchQuery` into the engine's API and its results into a `SearchResponse`, and register the class from your package's `Config/Registrar.php`. `.env` still wins over it (`search.engine`):

  ```php
  public static function Search(): array
  {
      return ['engine' => MyEngine::class, 'host' => 'http://127.0.0.1:1234'];
  }
  ```

  `search()` must never throw: log, return null, and the shop answers from the database. Highlighted attributes wrap matches in `Highlight::PRE` and `Highlight::POST`. The Meilisearch add-on is the reference implementation.
- **Another searchable entity:** implement `IndexerInterface` in its domain and add it from that domain's `Config/Registrar.php` (the list is appended, see Catalog):

  ```php
  public static function Search(): array
  {
      return ['indexers' => [MyIndexer::class]];
  }
  ```

  Queue updates with `(new IndexQueue())->entities('<uid>', $ids)` or `->full('<uid>')` from event listeners.
- **Tests** use `Tests\Support\Search\FakeEngine`, an in-memory engine that records the queries and answers with a given `SearchResponse` (`SearchFixtures::useFakeSearch()`), or `useDatabaseSearch()` for the default engine.
