<?php

declare(strict_types=1);

namespace IgniterShop\Core\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Core\Config\Install;
use IgniterShop\Core\Libraries\PlatformVersion;
use Override;

/**
 * One-shot bootstrap of an install: publish assets, run the migrations of
 * every namespace, then seed the base data (IgniterShop\Core\Config\Install).
 * Every domain of the platform is always on, so there is nothing to install
 * or enable. Safe to run again; it only does what is missing.
 *
 * @internal
 */
final class InitApp extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'app:init';
    protected $description = 'Initialize the application: publish assets, migrate and seed the base data.';
    protected $usage       = 'app:init';

    #[Override]
    public function run(array $params): void
    {
        CLI::write(lang('App.init.version', [PlatformVersion::installed()->label()]), 'green');

        CLI::write(lang('App.init.publishing'), 'yellow');
        $this->call('publish');

        // Every namespace in one run, ordered by the migrations' timestamps,
        // so a table is created before the tables that reference it
        CLI::write(lang('App.init.migrating'), 'yellow');
        $this->call('migrate', ['all' => null]);

        // Base data every shop needs (tax classes, payment and shipping
        // methods, legal pages), in the order of Install::$seeders; each
        // seeder skips what already exists
        CLI::write(lang('App.init.seeding'), 'yellow');

        foreach (config(Install::class)->seeders as $seeder) {
            if (class_exists($seeder)) {
                $this->call('db:seed', [$seeder]);
            }
        }

        // One user per group to sign in as from the login page. A no-op
        // anywhere but development on the Dev::$host base URL.
        CLI::write(lang('App.init.devUsers'), 'yellow');
        $this->call('db:seed', ['IgniterShop\\Users\\Database\\Seeds\\DevUsersSeeder']);

        CLI::write(lang('App.init.clearingCache'), 'yellow');
        $this->call('cache:clear');

        CLI::write(lang('App.init.done'), 'green');
    }
}
