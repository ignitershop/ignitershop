<?php

declare(strict_types=1);

namespace IgniterShop\Users\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\I18n\Time;
use IgniterShop\Users\Models\UserModel;
use Override;

/**
 * Deletes accounts that were never activated, registered more than
 * Auth::$inactiveAccountDays (7) days ago, so their e-mail address can
 * register again. Meant to run daily from cron.
 *
 * @internal
 */
final class PruneInactiveUsers extends BaseCommand
{
    protected $group       = 'Users';
    protected $name        = 'users:prune-inactive';
    protected $description = 'Deletes accounts that were never activated, registered more than 7 days ago.';
    protected $usage       = 'users:prune-inactive [--days N]';
    protected $options     = [
        '--days' => 'Age in days (default: Auth config inactiveAccountDays, 7).',
    ];

    #[Override]
    public function run(array $params): int
    {
        $days = $params['days'] ?? CLI::getOption('days') ?? setting('Auth.inactiveAccountDays');

        if (! is_numeric($days) || (int) $days < 1 || (string) (int) $days !== (string) $days) {
            CLI::error(lang('Users.prune.invalidDays'));

            return EXIT_USER_INPUT;
        }

        $cutoff  = Time::now()->subDays((int) $days)->toDateTimeString();
        $deleted = model(UserModel::class, false)->pruneInactive($cutoff);

        CLI::write(lang('Users.prune.done', [$deleted, (int) $days]), 'green');

        return EXIT_SUCCESS;
    }
}
