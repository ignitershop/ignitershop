<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Inquiries\Services\InquiryService;

/**
 * Marks quotes whose last valid day is over, and that were not ordered, as
 * expired. Meant to run daily from cron (app/Config/Tasks.php).
 *
 * @internal
 */
final class ExpireInquiries extends BaseCommand
{
    protected $group       = 'Inquiries';
    protected $name        = 'inquiries:expire';
    protected $description = 'Marks quotes past their validity, and not ordered, as expired.';
    protected $usage       = 'inquiries:expire';

    public function run(array $params): int
    {
        $expired = (new InquiryService())->expire();

        CLI::write(lang('Inquiries.expire.done', [$expired]), 'green');

        return EXIT_SUCCESS;
    }
}
