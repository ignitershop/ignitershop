<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Contracts;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Data\DashboardNotice;

/**
 * Something on the dashboard that needs the admin's attention (missing
 * translations, an unfinished setup, …). Registered in
 * `Config\Dashboard::$noticeProviders` from a domain's Registrar.
 */
interface DashboardNoticeProviderInterface
{
    /**
     * @return list<DashboardNotice> none when there is nothing to say, or the user may not act on it
     */
    public function notices(User $user): array;
}
