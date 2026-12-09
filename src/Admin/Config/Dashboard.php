<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Contracts\DashboardStatsProviderInterface;

/**
 * Settings of the admin dashboard.
 */
class Dashboard extends BaseConfig
{
    /**
     * Seconds the sales figures (KPIs, chart, top products) are cached.
     * 0 turns the cache off. Latest orders and low stock are always live.
     */
    public int $cacheTtl = 300;

    /**
     * Where the sales figures, latest orders and low stock come from. The
     * Orders domain sets its own from its Registrar:
     *
     *     public static function Dashboard(): array
     *     {
     *         return ['statsProvider' => DashboardStats::class];
     *     }
     *
     * Null: the dashboard shows only its notices and a welcome card.
     *
     * @var class-string<DashboardStatsProviderInterface>|null
     */
    public ?string $statsProvider = null;

    /**
     * Classes that put notices at the top of the dashboard. A domain
     * appends its own from its Config/Registrar.php:
     *
     *     public static function Dashboard(): array
     *     {
     *         return ['noticeProviders' => [['class' => MyNotice::class, 'order' => 50]]];
     *     }
     *
     * Shown by `order` (lower first, 100 when left out or when the entry
     * is just the class name), not in the order the domains are loaded.
     *
     * @var list<array{class: class-string<DashboardNoticeProviderInterface>, order?: int}|class-string<DashboardNoticeProviderInterface>>
     */
    public array $noticeProviders = [];
}
