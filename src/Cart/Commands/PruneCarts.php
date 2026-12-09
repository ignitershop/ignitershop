<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Services\CartService;

/**
 * Deletes abandoned carts: no order and untouched for 90 days (by default).
 * Meant to run daily from cron.
 *
 * @internal
 */
final class PruneCarts extends BaseCommand
{
    protected $group       = 'Cart';
    protected $name        = 'cart:prune';
    protected $description = 'Deletes carts without an order that were not touched for 90 days.';
    protected $usage       = 'cart:prune [--days N]';
    protected $options     = [
        '--days' => 'Age in days (default: Cart config lifetimeDays, 90).',
    ];

    public function run(array $params): int
    {
        $days = $params['days'] ?? CLI::getOption('days') ?? config(CartConfig::class)->lifetimeDays;

        if (! is_numeric($days) || (int) $days < 1 || (string) (int) $days !== (string) $days) {
            CLI::error(lang('Cart.prune.invalidDays'));

            return EXIT_USER_INPUT;
        }

        $deleted = (new CartService())->prune((int) $days);

        CLI::write(lang('Cart.prune.done', [$deleted, (int) $days]), 'green');

        return EXIT_SUCCESS;
    }
}
