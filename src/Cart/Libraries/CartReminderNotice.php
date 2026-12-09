<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Data\DashboardNotice;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Services\CartReminderService;

/**
 * Cart reminder figures on the dashboard, for staff who manage orders:
 * carts reminded in the last CartReminders::$statsDays days and how many
 * of them became orders. Shown while reminders are on, or while there is
 * something to report.
 */
class CartReminderNotice implements DashboardNoticeProviderInterface
{
    public function __construct(private readonly CartReminderService $reminders = new CartReminderService())
    {
    }

    public function notices(User $user): array
    {
        if (! $user->can('orders.manage')) {
            return [];
        }

        $stats = $this->reminders->stats();

        if (! $this->reminders->isEnabled() && $stats['sent'] === 0) {
            return [];
        }

        $days = CartReminders::current()->statsDays;

        return [
            new DashboardNotice(
                lang('Cart.reminder.dashboard.title'),
                lang('Cart.reminder.dashboard.text', [$days, $stats['sent'], $stats['recovered']]),
                null,
                null,
                DashboardNotice::INFO,
                'mail-forward',
            ),
        ];
    }
}
