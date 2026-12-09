<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Feeds\Libraries\FeedGenerator;
use IgniterShop\Feeds\Libraries\FeedRegistry;
use Throwable;

/**
 * Regenerates the product feeds into writable/cache/feeds.
 *
 *   php spark feeds:generate          # every enabled feed
 *   php spark feeds:generate google   # one feed
 *
 * Runs hourly from app/Config/Tasks.php.
 *
 * @internal
 */
final class GenerateFeeds extends BaseCommand
{
    protected $group       = 'Feeds';
    protected $name        = 'feeds:generate';
    protected $description = 'Regenerates the product feeds for shopping sites.';
    protected $usage       = 'feeds:generate [id]';
    protected $arguments   = [
        'id' => 'Only this feed (e.g. google). Default: every enabled feed.',
    ];

    public function run(array $params): int
    {
        $registry = new FeedRegistry();
        $only     = isset($params[0]) && is_string($params[0]) && $params[0] !== '' ? $params[0] : null;

        if ($only !== null && ! $registry->isEnabled($only)) {
            CLI::error('Unknown or disabled feed "' . $only . '". Enabled: ' . implode(', ', $registry->enabledIds()));

            return EXIT_USER_INPUT;
        }

        $generator = new FeedGenerator(registry: $registry);
        $status    = EXIT_SUCCESS;

        foreach ($only === null ? $registry->enabledIds() : [$only] as $id) {
            try {
                $run = $generator->generate($id);
                CLI::write(sprintf('%s: %d items, %d skipped, %.2f s', $id, $run->items, $run->skippedCount(), $run->seconds), 'green');
            } catch (Throwable $e) {
                CLI::error($id . ': ' . $e->getMessage());
                $status = EXIT_ERROR;
            }
        }

        return $status;
    }
}
