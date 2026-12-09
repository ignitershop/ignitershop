<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use IgniterShop\Cart\Data\ReminderCandidate;
use IgniterShop\Cart\Services\CartReminderService;

/**
 * Queues the abandoned cart reminder e-mails that are due. Meant to run
 * every 15 minutes from cron; does nothing while `cartreminders.enabled`
 * is off. `--dry-run` lists the carts without marking or queueing.
 *
 * @internal
 */
final class RemindCarts extends BaseCommand
{
    protected $group       = 'Cart';
    protected $name        = 'cart:remind';
    protected $description = 'Queues reminder e-mails for abandoned carts (see docs/cart-reminders.md).';
    protected $usage       = 'cart:remind [--dry-run]';
    protected $options     = [
        '--dry-run' => 'List the carts that would get a reminder; send nothing.',
    ];

    public function run(array $params): int
    {
        $service = new CartReminderService();
        $dryRun  = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;

        if (! $service->isEnabled() && ! $dryRun) {
            CLI::write(lang('Cart.reminder.command.disabled'), 'yellow');

            return EXIT_SUCCESS;
        }

        $carts = $service->run($dryRun);

        if ($dryRun) {
            foreach ($carts as $candidate) {
                CLI::write(self::describe($candidate));
            }

            CLI::write(lang('Cart.reminder.command.wouldSend', [count($carts)]), 'green');

            return EXIT_SUCCESS;
        }

        CLI::write(lang('Cart.reminder.command.queued', [count($carts)]), 'green');

        return EXIT_SUCCESS;
    }

    /**
     * One line per cart: public id, masked address, reminder number, lines.
     */
    private static function describe(ReminderCandidate $candidate): string
    {
        return lang('Cart.reminder.command.line', [
            $candidate->cart->public_id,
            self::mask($candidate->email),
            $candidate->number,
            count($candidate->totals->lines),
        ]);
    }

    /**
     * "j***@example.com": enough to recognise, not a full address in logs.
     */
    private static function mask(string $email): string
    {
        $at = strrpos($email, '@');

        if ($at === false || $at < 1) {
            return '***';
        }

        return mb_substr($email, 0, 1) . '***' . substr($email, $at);
    }
}
