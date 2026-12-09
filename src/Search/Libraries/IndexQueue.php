<?php

declare(strict_types=1);

namespace IgniterShop\Search\Libraries;

use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Jobs\ReindexJob;

/**
 * Queues ReindexJobs on the `search` queue. Nothing is queued while the
 * engine keeps no index (the database engine, or search disabled).
 *
 * One admin save fires several change events for the same product (the
 * product, each translation, its categories); the same job is queued once
 * per request.
 *
 * @internal
 */
final class IndexQueue
{
    /**
     * Payloads queued in this request.
     *
     * @var array<string, true>
     */
    private static array $queued = [];

    private readonly SearchEngineInterface $engine;

    public function __construct(?SearchEngineInterface $engine = null)
    {
        $this->engine = $engine ?? service('search');
    }

    /**
     * Reindexes some entities of an index (e.g. product ids).
     *
     * @param list<int> $entityIds
     */
    public function entities(string $index, array $entityIds): void
    {
        $entityIds = array_values(array_unique(array_filter($entityIds, static fn (int $id): bool => $id > 0)));
        sort($entityIds);

        if ($entityIds !== []) {
            $this->push(['index' => $index, 'ids' => $entityIds]);
        }
    }

    /**
     * Reindexes a whole index.
     */
    public function full(string $index, bool $fresh = false): void
    {
        $this->push(['index' => $index, 'fresh' => $fresh]);
    }

    /**
     * Forgets what this request queued (tests, long-running workers).
     */
    public static function forget(): void
    {
        self::$queued = [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function push(array $payload): void
    {
        if (! $this->engine->isEnabled()) {
            return;
        }

        $key = json_encode($payload, JSON_THROW_ON_ERROR);

        if (isset(self::$queued[$key])) {
            return;
        }

        $result = service('queue')->push($this->engine->config()->queue, ReindexJob::NAME, $payload);

        if (! $result->getStatus()) {
            log_message('error', 'Search: could not queue a reindex of {index}: {error}', [
                'index' => (string) $payload['index'],
                'error' => (string) $result->getError(),
            ]);

            return;
        }

        self::$queued[$key] = true;
    }
}
