<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Libraries\ReviewRequestMailer;
use IgniterShop\Reviews\Services\ReviewRequests;

/**
 * Queues review requests for sent orders (docs/reviews.md). Does nothing
 * while requests are off in Marketing › Reviews › Settings, except with
 * --dry-run, which only lists the orders.
 *
 * @internal
 */
final class RequestReviews extends BaseCommand
{
    protected $group       = 'Reviews';
    protected $name        = 'reviews:request';
    protected $description = 'Queues review request e-mails for sent orders (see docs/reviews.md).';
    protected $usage       = 'reviews:request [--dry-run]';
    protected $options     = ['--dry-run' => 'List the orders that would be asked, send nothing.'];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $config   = ReviewsConfig::current();
        $dryRun   = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $requests = new ReviewRequests($config);

        if (! $config->requestsEnabled && ! $dryRun) {
            return EXIT_SUCCESS;
        }

        $mailer = new ReviewRequestMailer($config);
        $queued = 0;

        foreach ($requests->candidates() as $orderId) {
            if ($dryRun) {
                CLI::write((string) $orderId);

                continue;
            }

            if ($requests->claim($orderId) && $mailer->queue($orderId)) {
                $queued++;
            }
        }

        if (! $dryRun) {
            CLI::write(lang('Reviews.request.queued', [$queued]));
        }

        return EXIT_SUCCESS;
    }
}
