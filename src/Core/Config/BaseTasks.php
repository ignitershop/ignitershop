<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Tasks\Config\Tasks;
use CodeIgniter\Tasks\Scheduler;
use IgniterShop\Core\Libraries\Schedule;
use Override;

/**
 * The platform's scheduled jobs for codeigniter4/tasks
 * (IgniterShop\Core\Libraries\Schedule). An installation's
 * `app/Config/Tasks.php` extends this class; a shop with jobs of its own
 * overrides init() and calls the parent first:
 *
 *     namespace Config;
 *
 *     class Tasks extends \IgniterShop\Core\Config\BaseTasks
 *     {
 *         public function init(Scheduler $schedule)
 *         {
 *             parent::init($schedule);
 *
 *             $schedule->command('shop:report')->daily('06:00 am')->named('shop:report');
 *         }
 *     }
 *
 * The production cron runs `php spark tasks:run` every minute; switch the
 * scheduler on once with `php spark tasks:enable`.
 */
class BaseTasks extends Tasks
{
    public bool $logPerformance = true;
    public int $maxLogsPerTask  = 10;

    /**
     * @return void
     */
    #[Override]
    public function init(Scheduler $schedule)
    {
        Schedule::register($schedule);
    }
}
