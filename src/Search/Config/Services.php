<?php

declare(strict_types=1);

namespace IgniterShop\Search\Config;

use CodeIgniter\Config\BaseService;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Libraries\IndexerRegistry;
use UnexpectedValueException;

class Services extends BaseService
{
    /**
     * The search engine: `Config\Search::$engine`, by default the
     * database (Libraries\DatabaseEngine).
     */
    public static function search(bool $getShared = true): SearchEngineInterface
    {
        if ($getShared) {
            return static::getSharedInstance('search');
        }

        $config = config(SearchConfig::class);
        $class  = $config->engine;
        $engine = new $class($config);

        if (! $engine instanceof SearchEngineInterface) {
            throw new UnexpectedValueException('Config\Search::$engine must implement ' . SearchEngineInterface::class . '.');
        }

        return $engine;
    }

    /**
     * The registry of searchable-entity indexers.
     */
    public static function searchIndexers(bool $getShared = true): IndexerRegistry
    {
        if ($getShared) {
            return static::getSharedInstance('searchIndexers');
        }

        return new IndexerRegistry();
    }
}
