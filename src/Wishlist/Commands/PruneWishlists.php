<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Services\WishlistService;

/**
 * Deletes guest wishlists nobody touched for 180 days (by default). Lists
 * of accounts stay. Meant to run daily from cron.
 *
 * @internal
 */
final class PruneWishlists extends BaseCommand
{
    protected $group       = 'Wishlist';
    protected $name        = 'wishlist:prune';
    protected $description = 'Deletes guest wishlists that were not touched for 180 days.';
    protected $usage       = 'wishlist:prune [--days N]';
    protected $options     = [
        '--days' => 'Age in days (default: Wishlist config lifetimeDays, 180).',
    ];

    public function run(array $params): int
    {
        $days = $params['days'] ?? CLI::getOption('days') ?? config(WishlistConfig::class)->lifetimeDays;

        if (! is_numeric($days) || (int) $days < 1 || (string) (int) $days !== (string) $days) {
            CLI::error(lang('Wishlist.prune.invalidDays'));

            return EXIT_USER_INPUT;
        }

        $deleted = (new WishlistService())->prune((int) $days);

        CLI::write(lang('Wishlist.prune.done', [$deleted, (int) $days]), 'green');

        return EXIT_SUCCESS;
    }
}
