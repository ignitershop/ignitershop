<?php

declare(strict_types=1);

namespace IgniterShop\Users\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Users\Models\UserModel;
use Override;

/**
 * Deletes accounts that were never activated, registered more than
 * Auth::$inactiveAccountDays days ago, so their e-mail address can
 * register again. Staff accounts and accounts with an order are kept.
 * Null or 0 days turns it off. Fires `user.pruned` (int $userId) for each
 * deleted account. Meant to run daily from cron.
 *
 * @internal
 */
final class PruneInactiveUsers extends BaseCommand
{
    public const string EVENT = 'user.pruned';

    protected $group       = 'Users';
    protected $name        = 'users:prune-inactive';
    protected $description = 'Deletes accounts that were never activated, older than Auth::$inactiveAccountDays days.';
    protected $usage       = 'users:prune-inactive [--days N] [--dry-run]';
    protected $options     = [
        '--days'    => 'Age in days (default: Auth config inactiveAccountDays).',
        '--dry-run' => 'Only count the accounts that would be deleted.',
    ];

    #[Override]
    public function run(array $params): int
    {
        $days = $params['days'] ?? CLI::getOption('days');

        if ($days === null) {
            $days = setting('Auth.inactiveAccountDays');

            if ($days === null || $days === '' || (int) $days === 0) {
                CLI::write(lang('Users.prune.off'));

                return EXIT_SUCCESS;
            }
        }

        if (! is_numeric($days) || (int) $days < 1 || (string) (int) $days !== (string) $days) {
            CLI::error(lang('Users.prune.invalidDays'));

            return EXIT_USER_INPUT;
        }

        $users  = model(UserModel::class, false);
        $cutoff = Time::now()->subDays((int) $days)->toDateTimeString();
        $ids    = $users->findInactiveIds($cutoff);

        if (array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null) {
            CLI::write(lang('Users.prune.dryRun', [count($ids), (int) $days]), 'yellow');

            return EXIT_SUCCESS;
        }

        $db = db_connect(config('Auth')->DBGroup);
        $db->transStart();
        $deleted = $users->deleteInactive($ids);

        foreach ($deleted as $id) {
            Events::trigger(self::EVENT, $id);
        }

        $db->transComplete();

        if (! $db->transStatus()) {
            CLI::error(lang('Users.prune.failed'));

            return EXIT_ERROR;
        }

        CLI::write(lang('Users.prune.done', [count($deleted), (int) $days]), 'green');

        return EXIT_SUCCESS;
    }
}
