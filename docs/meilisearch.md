# Meilisearch

The add-on `ignitershop/meilisearch` (namespace `IgniterShop\Meilisearch`) makes [Meilisearch](https://www.meilisearch.com/) the [search engine](search.md) of the storefront: ranked results with typo tolerance, highlighted matches, facet counts on the search page and on category pages. Without it the shop searches the database.

## Install

!!! note
    The Slovak country pack and the add-ons are not published yet; they follow after IgniterShop 0.1.

```sh
composer require ignitershop/meilisearch
```

CodeIgniter discovers the add-on by its namespace; its `Config\Registrar` sets `Config\Search::$engine` to `Libraries\MeilisearchEngine` and the default host. Nothing is wired by hand. Then point it at a Meilisearch and switch search on in `.env`:

```ini
search.enabled = true
search.host = http://127.0.0.1:7700
search.apiKey = <key>
search.indexPrefix = myshop_
```

and build the index once; later changes go through the `search` queue:

```sh
php spark search:reindex
php spark queue:work search
```

## Configuration

The connection is IgniterShop's `search.*` (see [Search](search.md#configuration)); `search.host` defaults to `http://127.0.0.1:7700` with the add-on installed. Settings only Meilisearch knows are in `IgniterShop\Meilisearch\Config\Meilisearch`, overridable as `meilisearch.<property>`:

| Key | Default | Meaning |
|---|---|---|
| `meilisearch.typoOneTypoMinChars`, `meilisearch.typoTwoTyposMinChars` | `5`, `9` | Shortest word with one, two typos allowed. Never on an indexer's exact attributes (SKUs) |
| `meilisearch.maxValuesPerFacet` | `300` | Values counted per facet |
| `meilisearch.maxTotalHits` | `5000` | Hits a search can page through |

## How it works

- Every index uid gets `search.indexPrefix`, and the engine never touches an index outside it: several apps or environments can share one Meilisearch. In production give the shop a key limited to `<prefix>*`.
- `ensureIndex()` creates the index and pushes its settings (searchable, filterable and sortable attributes from the indexer, typo tolerance, faceting, pagination). Documents go in batches of `search.batchSize`; syncing some products also deletes the documents they no longer have.
- A `SearchQuery` becomes Meilisearch search parameters: filters as filter expressions with typed values (strings JSON-quoted, so nothing a customer types becomes filter syntax), sort as `attribute:direction`, highlight tags `Highlight::PRE` / `Highlight::POST`.
- A failed search is logged as a warning (class and message, never the key), returns null, and keeps the shop on the database for `search.unavailableFor` seconds. A failed index job throws, so the queue retries it.

## Tests

The add-on's tests run on their own like a country pack's ([Testing a pack or an add-on](country-packs.md#testing-a-pack-or-an-add-on)): `composer test` in the add-on with a test database in its `.env`. They never talk to a real Meilisearch: `Tests\Support\Meilisearch\FakeMeilisearch` is a PSR-18 client handed to `MeilisearchEngine` that records the requests and answers like the server.
