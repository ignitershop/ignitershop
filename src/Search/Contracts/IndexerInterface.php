<?php

declare(strict_types=1);

namespace IgniterShop\Search\Contracts;

use CodeIgniter\I18n\Time;

/**
 * An Indexer describes how one entity type is mirrored into a search
 * engine's index.
 *
 * Each searchable domain ships its Indexer next to its own code and adds
 * it to `Config\Search::$indexers` from its own Registrar, so adding an
 * entity to search never touches the Search domain.
 */
interface IndexerInterface
{
    /**
     * Unique index id within the engine, without the configured prefix,
     * e.g. `products`.
     */
    public function indexUid(): string;

    /**
     * Name of the document primary-key field.
     */
    public function primaryKey(): string;

    /**
     * Attributes the engine matches the query against, most important
     * first (ranking respects this order).
     *
     * @return list<string>
     */
    public function searchableAttributes(): array;

    /**
     * Attributes usable in filters and facets.
     *
     * @return list<string>
     */
    public function filterableAttributes(): array;

    /**
     * @return list<string>
     */
    public function sortableAttributes(): array;

    /**
     * Attributes that must match exactly: typo tolerance is off for them
     * (identifiers such as SKUs).
     *
     * @return list<string>
     */
    public function exactAttributes(): array;

    /**
     * Engine-specific index settings merged into the settings payload
     * (ranking rules, …); an engine ignores what it does not know. Prefer
     * none: the engine's own config holds its defaults.
     *
     * @return array<string, mixed>
     */
    public function extraSettings(): array;

    /**
     * Every document for a (re)index. With `$since`, only the documents
     * changed at or after that instant.
     *
     * @return iterable<array<string, mixed>>
     */
    public function documents(?Time $since = null): iterable;

    /**
     * The current documents of some entities (e.g. product ids). An entity
     * that must not be searchable any more yields nothing.
     *
     * @param list<int> $entityIds
     *
     * @return iterable<array<string, mixed>>
     */
    public function documentsFor(array $entityIds): iterable;

    /**
     * Every document id the entities can have in the index, so the ones
     * documentsFor() no longer yields are deleted.
     *
     * @param list<int> $entityIds
     *
     * @return list<int|string>
     */
    public function documentIdsFor(array $entityIds): array;
}
