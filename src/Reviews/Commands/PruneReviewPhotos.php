<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Reviews\Services\ReviewService;

/**
 * Keeps the photos of reviews that are not approved out of the public
 * folder and deletes those of reviews rejected longer than
 * ReviewPhotos::$rejectedPhotoDays ago. Meant to run daily from cron
 * (app/Config/Tasks.php).
 *
 * @internal
 */
final class PruneReviewPhotos extends BaseCommand
{
    protected $group       = 'Reviews';
    protected $name        = 'reviews:prune-photos';
    protected $description = 'Deletes the photos of reviews rejected long enough ago.';
    protected $usage       = 'reviews:prune-photos';

    public function run(array $params): int
    {
        $pruned = (new ReviewService())->prunePhotos();

        CLI::write(lang('Reviews.prune.done', [$pruned]), 'green');

        return EXIT_SUCCESS;
    }
}
