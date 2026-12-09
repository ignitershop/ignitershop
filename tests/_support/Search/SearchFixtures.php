<?php

declare(strict_types=1);

namespace Tests\Support\Search;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Libraries\DatabaseEngine;
use IgniterShop\Search\Libraries\IndexQueue;

/**
 * Switches search on against a FakeEngine for one test, or onto the
 * database engine. Call forgetSearch() in tearDown().
 */
trait SearchFixtures
{
    protected function useFakeSearch(bool $enabled = true): FakeEngine
    {
        $config          = new SearchConfig();
        $config->enabled = $enabled;
        Factories::injectMock('config', SearchConfig::class, $config);

        $fake = new FakeEngine($config);
        Services::injectMock('search', $fake);
        IndexQueue::forget();

        return $fake;
    }

    /**
     * The default engine, whatever an installed add-on registers.
     */
    protected function useDatabaseSearch(): void
    {
        $config         = new SearchConfig();
        $config->engine = DatabaseEngine::class;
        Factories::injectMock('config', SearchConfig::class, $config);
        Services::injectMock('search', new DatabaseEngine($config));
        IndexQueue::forget();
    }

    protected function forgetSearch(): void
    {
        Factories::reset('config');
        Services::resetSingle('search');
        Services::resetSingle('searchIndexers');
        IndexQueue::forget();
    }

    /**
     * Payloads of the jobs queued on the `search` queue.
     *
     * @return list<array<string, mixed>>
     */
    protected function queuedSearchJobs(): array
    {
        return array_map(static function (array $row): array {
            $payload = json_decode((string) $row['payload'], true);

            return (array) ($payload['data'] ?? []);
        }, db_connect()->table('queue_jobs')->where('queue', 'search')->orderBy('id')->get()->getResultArray());
    }
}
