<?php

declare(strict_types=1);

namespace IgniterShop\Search\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Libraries\IndexerRegistry;

/**
 * Reindex on the `search` queue (`php spark queue:work search`).
 *
 * Payload: `{index?: string, ids?: list<int>, fresh?: bool}`.
 * - with `ids`: those entities only (queued by the catalog change events);
 *   documents they no longer have are deleted;
 * - without: the whole index, after deleting every document when `fresh`;
 * - without `index`: every registered index.
 *
 * A failure (the engine down) throws, so the queue tries again later.
 *
 * @internal
 */
final class ReindexJob extends BaseJob implements JobInterface
{
    public const string NAME = 'search-reindex';

    protected int $tries      = 3;
    protected int $retryAfter = 60;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data, private readonly ?SearchEngineInterface $engine = null, private readonly ?IndexerRegistry $registry = null)
    {
        parent::__construct($data);
    }

    public function process(): void
    {
        $engine = $this->engine ?? service('search');

        if (! $engine->isEnabled()) {
            return;
        }

        $registry = $this->registry ?? service('searchIndexers');
        $only     = isset($this->data['index']) ? (string) $this->data['index'] : null;
        $indexers = $registry->all();

        if ($only !== null) {
            $indexer = $registry->get($only);

            if ($indexer === null) {
                log_message('warning', 'search-reindex: unknown index {index}', ['index' => $only]);

                return;
            }

            $indexers = [$only => $indexer];
        }

        $ids = array_values(array_map(intval(...), (array) ($this->data['ids'] ?? [])));

        foreach ($indexers as $uid => $indexer) {
            // Settings first: the first change may come before any full reindex.
            $engine->ensureIndex($indexer);

            if ($ids !== []) {
                $count = $engine->syncEntities($indexer, $ids);
            } else {
                if ((bool) ($this->data['fresh'] ?? false)) {
                    $engine->clear($indexer);
                }

                $count = $engine->indexDocuments($indexer);
            }

            log_message('info', 'search-reindex: {count} documents pushed to {uid}', ['count' => $count, 'uid' => $uid]);
        }
    }
}
