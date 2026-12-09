<?php

declare(strict_types=1);

namespace IgniterShop\Search\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;
use Throwable;

/**
 * (Re)index searchable entities into the search engine.
 *
 *   php spark search:reindex                  # every index, full
 *   php spark search:reindex --index products
 *   php spark search:reindex --since "-10 minutes"
 *   php spark search:reindex --fresh          # delete the index's documents first
 *
 * Only indexes with the configured prefix are touched.
 *
 * @internal
 */
final class Reindex extends BaseCommand
{
    protected $group       = 'Search';
    protected $name        = 'search:reindex';
    protected $description = 'Pushes searchable entities into the search engine.';
    protected $usage       = 'search:reindex [options]';
    protected $options     = [
        '--index' => 'Reindex only this index uid (e.g. products). Default: all.',
        '--since' => 'Only documents changed since this time (strtotime expression, e.g. "-10 minutes").',
        '--fresh' => 'Delete every document in the index first (drops stale records).',
    ];

    public function run(array $params): int
    {
        $engine = service('search');

        // The database engine keeps no index, so there is nothing to do: not
        // an error, or the nightly schedule would log one on every shop
        // without a search engine add-on.
        if (! $engine->isEnabled()) {
            CLI::write('Search is disabled or runs on the database, which keeps no index; nothing to reindex. Install an engine add-on and set search.enabled = true to use one.');

            return EXIT_SUCCESS;
        }

        if (! $engine->isReachable()) {
            CLI::error('The search engine is not reachable at ' . $engine->host() . '.');

            return EXIT_ERROR;
        }

        $registry = service('searchIndexers');
        $indexers = $registry->all();
        $only     = $this->stringOption('index', $params);

        if ($only !== null) {
            $indexer = $registry->get($only);

            if ($indexer === null) {
                CLI::error('Unknown index "' . $only . '". Known: ' . implode(', ', array_keys($indexers)));

                return EXIT_USER_INPUT;
            }

            $indexers = [$only => $indexer];
        }

        $since = null;
        $raw   = $this->stringOption('since', $params);

        if ($raw !== null) {
            try {
                $since = Time::parse($raw);
            } catch (Throwable) {
                CLI::error('Could not parse --since "' . $raw . '".');

                return EXIT_USER_INPUT;
            }
        }

        $fresh = CLI::getOption('fresh') !== null || array_key_exists('fresh', $params);
        $total = 0;

        foreach ($indexers as $uid => $indexer) {
            CLI::write('Indexing "' . $engine->prefixedUid($uid) . '"…', 'cyan');

            try {
                $engine->ensureIndex($indexer);

                if ($fresh) {
                    $engine->clear($indexer);
                    CLI::write('  cleared existing documents', 'dark_gray');
                }

                $count = $engine->indexDocuments($indexer, $since);
            } catch (Throwable $exception) {
                CLI::error('  failed: ' . $exception->getMessage());

                return EXIT_ERROR;
            }

            $total += $count;
            CLI::write('  ' . $count . ' documents queued', 'green');
        }

        CLI::write('Done. ' . $total . ' documents pushed; the engine may index them asynchronously.', 'green');

        return EXIT_SUCCESS;
    }

    /**
     * Supports `--opt value` and `--opt=value`.
     *
     * @param array<int|string, mixed> $params
     */
    private function stringOption(string $name, array $params): ?string
    {
        $value = CLI::getOption($name);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (isset($params[$name]) && is_string($params[$name]) && $params[$name] !== '') {
            return $params[$name];
        }

        foreach (array_keys($params) as $key) {
            if (is_string($key) && str_starts_with($key, $name . '=')) {
                return substr($key, strlen($name) + 1);
            }
        }

        return null;
    }
}
