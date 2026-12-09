<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Config;

use IgniterShop\Cart\Jobs\CartReminderJob;
use IgniterShop\Cart\Libraries\CartReminderMailer;
use IgniterShop\Cart\Libraries\CartReminderNotice;

/**
 * The cart reminder queue job, its dashboard card and its admin page. Keyed arrays are
 * merged into the defaults and lists appended.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return [
            'jobHandlers' => [
                CartReminderMailer::JOB => CartReminderJob::class,
            ],
        ];
    }

    /**
     * Registered with the Admin domain's Dashboard config.
     *
     * @return array{noticeProviders: list<array{class: class-string, order: int}>}
     */
    public static function Dashboard(): array
    {
        return [
            'noticeProviders' => [['class' => CartReminderNotice::class, 'order' => 10]],
        ];
    }

    /**
     * Entries of the admin sidebar, see IgniterShop\Admin\Config\AdminMenu.
     *
     * @return array{items: list<array<string, int|string>>}
     */
    public static function AdminMenu(): array
    {
        return [
            'items' => [
                [
                    'section'    => 'marketing',
                    'label'      => 'Cart.reminder.admin.menu',
                    'route'      => 'admin-cart-reminders',
                    'icon'       => 'shopping-cart-share',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/cart-reminders*',
                    'order'      => 40,
                ],
            ],
        ];
    }
}
