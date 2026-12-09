<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Orders\Services\Shipments;

/**
 * Asks every carrier that tracks for the status of its open shipments and
 * moves the orders along: shipped once the carrier has the parcel,
 * completed once it is delivered. Meant to run hourly from the task
 * scheduler.
 *
 * @internal
 */
final class ShipmentsSync extends BaseCommand
{
    protected $group       = 'Orders';
    protected $name        = 'shipments:sync';
    protected $description = 'Updates the status of open shipments of every carrier and their orders.';
    protected $usage       = 'shipments:sync';

    public function run(array $params): int
    {
        $result = (new Shipments())->syncOpen();

        CLI::write(lang('Orders.shipments.syncDone', [$result['checked'], $result['failed'], $result['skipped']]), $result['failed'] > 0 ? 'yellow' : 'green');

        return $result['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
