<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Cells;

use IgniterShop\Mail\Config\Mail;

/**
 * The help line at the end of the account dashboard (slot
 * `account.dashboard`, registered in Config\Registrar), shown when
 * Mail::$emailHelpLine is on, the same switch as the line under the card of
 * the customer e-mails.
 *
 * @internal
 */
final class AccountHelpLine
{
    /**
     * @param array{customerId: int, userId: int} $params unused, the line is the same for everyone
     */
    public function dashboard(array $params): string
    {
        if (! config(Mail::class)->emailHelpLine) {
            return '';
        }

        return '<p class="text-sm text-ink-muted sm:col-span-2" data-dashboard-help>' . esc(lang('Mail.account.helpLine')) . '</p>';
    }
}
