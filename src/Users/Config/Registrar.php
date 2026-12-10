<?php

declare(strict_types=1);

namespace IgniterShop\Users\Config;

use IgniterShop\Users\Jobs\StaffInviteJob;
use IgniterShop\Users\Libraries\StaffInviteMailer;

/**
 * Registers the domain's queue job and its language files as overrides of
 * Shield's own. `jobHandlers` is a keyed array, so it is merged into the
 * package default instead of replacing it; `overrides` is a list, appended.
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
                StaffInviteMailer::JOB => StaffInviteJob::class,
            ],
        ];
    }

    /**
     * Makes Language/{en,sk}/Auth.php win over Shield's file of the same
     * name (e.g. "E-mailová adresa" instead of "Emailová adresa"), see
     * IgniterShop\Core\Config\Texts.
     *
     * @return array{overrides: list<string>}
     */
    public static function Texts(): array
    {
        return ['overrides' => ['IgniterShop\Users']];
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
                    'section'    => 'settings',
                    'label'      => 'Users.staff.nav',
                    'route'      => 'admin-staff',
                    'icon'       => 'users-group',
                    'permission' => 'users.manage',
                    'match'      => 'admin/staff*',
                    'order'      => 40,
                ],
            ],
        ];
    }
}
