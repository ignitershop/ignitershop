<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use RuntimeException;

/**
 * An admin search provider for the AdminSearchService tests.
 */
final class FailingSearch implements AdminSearchProviderInterface
{
    public static int $calls = 0;

    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        self::$calls++;

        throw new RuntimeException('Search backend is down');
    }
}
