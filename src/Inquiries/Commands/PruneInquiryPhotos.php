<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Inquiries\Services\InquiryService;

/**
 * Deletes the photos of requests that were never ordered, once they were
 * closed or kept long enough (Inquiries::$closedPhotoDays,
 * $photoRetentionDays). Meant to run daily from cron (app/Config/Tasks.php).
 *
 * @internal
 */
final class PruneInquiryPhotos extends BaseCommand
{
    protected $group       = 'Inquiries';
    protected $name        = 'inquiries:prune';
    protected $description = 'Deletes the photos of closed or old requests that were not ordered.';
    protected $usage       = 'inquiries:prune';

    public function run(array $params): int
    {
        $pruned = (new InquiryService())->prunePhotos();

        CLI::write(lang('Inquiries.prune.done', [$pruned]), 'green');

        return EXIT_SUCCESS;
    }
}
