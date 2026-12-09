<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Orders\Services\UnpaidOrders;

/**
 * Cancels orders still pending and unpaid after `Orders::$unpaidOrderLifetime`
 * days, with a payment method that requires prepayment, and puts their
 * stock back. Meant to run daily from the task scheduler.
 *
 * @internal
 */
final class ReleaseUnpaidOrders extends BaseCommand
{
    protected $group       = 'Orders';
    protected $name        = 'orders:release-unpaid';
    protected $description = 'Cancels prepayment orders left unpaid too long and returns their stock.';
    protected $usage       = 'orders:release-unpaid';

    public function run(array $params): int
    {
        $service = new UnpaidOrders();

        if (! $service->isEnabled()) {
            CLI::write(lang('Orders.unpaid.disabled'), 'yellow');

            return EXIT_SUCCESS;
        }

        $result = $service->release();

        CLI::write(lang('Orders.unpaid.done', [$result['cancelled'], $result['kept']]), 'green');

        return EXIT_SUCCESS;
    }
}
