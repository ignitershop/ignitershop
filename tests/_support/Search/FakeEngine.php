<?php

declare(strict_types=1);

namespace Tests\Support\Search;

use CodeIgniter\I18n\Time;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Contracts\IndexerInterface;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Data\SearchQuery;
use IgniterShop\Search\Data\SearchResponse;
use Override;
use RuntimeException;

/**
 * An in-memory search engine: it records what the shop asks of it and
 * answers searches with the response given to searchReturns(). down()
 * makes searches return null and index writes throw, like an engine that
 * cannot be reached.
 */
final class FakeEngine implements SearchEngineInterface
{
    /**
     * @var list<array{uid: string, query: SearchQuery}>
     */
    public array $searches = [];

    /**
     * @var list<string> calls, e.g. `ensureIndex:products`
     */
    public array $calls = [];

    /**
     * @var array<string, list<array<string, mixed>>> index uid => documents pushed
     */
    public array $documents = [];

    private SearchResponse $response;
    private bool $down = false;

    public function __construct(private readonly SearchConfig $config)
    {
        $this->response = new SearchResponse([], 0);
    }

    public function searchReturns(SearchResponse $response): self
    {
        $this->response = $response;

        return $this;
    }

    public function down(): self
    {
        $this->down = true;

        return $this;
    }

    public function lastQuery(): SearchQuery
    {
        $last = end($this->searches);

        if ($last === false) {
            throw new RuntimeException('No search was made.');
        }

        return $last['query'];
    }

    #[Override]
    public function config(): SearchConfig
    {
        return $this->config;
    }

    #[Override]
    public function isEnabled(): bool
    {
        return $this->config->enabled;
    }

    #[Override]
    public function isAvailable(): bool
    {
        return $this->isEnabled() && ! $this->down;
    }

    #[Override]
    public function host(): string
    {
        return 'fake';
    }

    #[Override]
    public function prefixedUid(string $uid): string
    {
        return $this->config->indexPrefix . $uid;
    }

    #[Override]
    public function isReachable(): bool
    {
        return ! $this->down;
    }

    #[Override]
    public function ensureIndex(IndexerInterface $indexer): void
    {
        $this->write('ensureIndex', $indexer);
    }

    #[Override]
    public function indexDocuments(IndexerInterface $indexer, ?Time $since = null): int
    {
        $this->write('indexDocuments', $indexer);

        return $this->store($indexer, $indexer->documents($since));
    }

    #[Override]
    public function syncEntities(IndexerInterface $indexer, array $entityIds): int
    {
        $this->write('syncEntities', $indexer);

        return $this->store($indexer, $indexer->documentsFor($entityIds));
    }

    #[Override]
    public function clear(IndexerInterface $indexer): void
    {
        $this->write('clear', $indexer);
        $this->documents[$indexer->indexUid()] = [];
    }

    #[Override]
    public function search(string $uid, SearchQuery $query): ?SearchResponse
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $this->searches[] = ['uid' => $uid, 'query' => $query];

        return $this->response;
    }

    private function write(string $call, IndexerInterface $indexer): void
    {
        if ($this->down) {
            throw new RuntimeException('Search engine unreachable');
        }

        $this->calls[] = $call . ':' . $indexer->indexUid();
    }

    /**
     * @param iterable<array<string, mixed>> $documents
     */
    private function store(IndexerInterface $indexer, iterable $documents): int
    {
        $count = 0;

        foreach ($documents as $document) {
            $this->documents[$indexer->indexUid()][] = $document;
            $count++;
        }

        return $count;
    }
}
