<?php

declare(strict_types=1);

namespace IgniterShop\Search\Libraries;

use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Contracts\IndexerInterface;

/**
 * Resolves the configured Indexers. A class that is missing (a disabled
 * domain) is skipped, so the registry never fatals.
 */
class IndexerRegistry
{
    /**
     * @var array<string, IndexerInterface> keyed by index uid
     */
    private array $indexers = [];

    public function __construct(?SearchConfig $config = null)
    {
        $config ??= config(SearchConfig::class);

        foreach ($config->indexers as $class) {
            if (! class_exists($class)) {
                continue;
            }

            $indexer = new $class();

            if ($indexer instanceof IndexerInterface) {
                $this->indexers[$indexer->indexUid()] = $indexer;
            }
        }
    }

    /**
     * @return array<string, IndexerInterface>
     */
    public function all(): array
    {
        return $this->indexers;
    }

    public function get(string $uid): ?IndexerInterface
    {
        return $this->indexers[$uid] ?? null;
    }
}
