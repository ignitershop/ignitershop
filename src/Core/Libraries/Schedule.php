<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\Tasks\Scheduler;

/**
 * The platform's scheduled jobs (codeigniter4/tasks). The installation's
 * app/Config/Tasks.php calls register() and may add jobs of its own; the
 * production cron runs `php spark tasks:run` every minute.
 */
final class Schedule
{
    public static function register(Scheduler $schedule): void
    {
        // Carts without an order, untouched for 90 days
        $schedule->command('cart:prune')->daily('03:00 am')->named('cart:prune');

        // Guest wishlists untouched for 180 days
        $schedule->command('wishlist:prune')->daily('03:05 am')->named('wishlist:prune');

        // Accounts never activated within Auth::$inactiveAccountDays
        $schedule->command('users:prune-inactive')->daily('03:10 am')->named('users:prune-inactive');

        // Abandoned cart reminder e-mails (off until cartreminders.enabled)
        $schedule->command('cart:remind')->everyFifteenMinutes()->named('cart:remind');

        // Review requests for sent orders (IgniterShop\Reviews, off until turned on)
        $schedule->command('reviews:request')->hourly()->named('reviews:request');

        // Quotes past their validity become expired
        $schedule->command('inquiries:expire')->daily('03:15 am')->named('inquiries:expire');

        // Photos of requests that were closed or kept long enough, not ordered
        $schedule->command('inquiries:prune')->daily('03:20 am')->named('inquiries:prune');

        // Prepayment orders left unpaid past Orders::$unpaidOrderLifetime are
        // cancelled, so their stock is not held for good
        $schedule->command('orders:release-unpaid')->daily('03:25 am')->named('orders:release-unpaid');

        // Photos of reviews rejected past ReviewPhotos::$rejectedPhotoDays
        $schedule->command('reviews:prune-photos')->daily('03:35 am')->named('reviews:prune-photos');

        // Shipment statuses from every carrier that tracks
        $schedule->command('shipments:sync')->hourly()->named('shipments:sync');

        // Full search reindex, catches anything the catalog events missed
        // (without --fresh, so the storefront search never runs on an empty index)
        $schedule->command('search:reindex')->daily('03:30 am')->named('search:reindex');

        // Product feeds (Google Merchant Center and those added by packs)
        $schedule->command('feeds:generate')->hourly()->named('feeds:generate');
    }
}
