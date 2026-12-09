<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;

/**
 * The admin's command palette (Ctrl+K / Cmd+K): global search and quick
 * actions. A domain adds its own from its Config/Registrar.php; both are
 * lists, so they are appended, and both are sorted by `order` (lower
 * first, 100 when left out), not by the order the domains are loaded in:
 *
 *     public static function AdminSearch(): array
 *     {
 *         return [
 *             'providers' => [['class' => OrderSearch::class, 'order' => 20]],
 *             'actions'   => [[
 *                 'label'      => 'Catalog.admin.products.new',  // language key
 *                 'route'      => 'admin-catalog-product-new',   // named route
 *                 'icon'       => 'plus',                        // Tabler icon (outline)
 *                 'permission' => 'catalog.manage',              // optional
 *                 'query'      => ['tab' => 'new'],              // optional, added to the URL
 *                 'order'      => 10,                            // optional
 *             ]],
 *         ];
 *     }
 *
 * The sidebar entries (AdminMenu) the user may open are quick actions too.
 */
class AdminSearch extends BaseConfig
{
    /**
     * The groups of the search results, in this order: products, orders,
     * customers, then the rest. An entry is a class name or
     * `['class' => …, 'order' => …]`.
     *
     * @var list<array{class: class-string<AdminSearchProviderInterface>, order?: int}|class-string<AdminSearchProviderInterface>>
     */
    public array $providers = [];

    /**
     * Quick actions besides the sidebar entries, shown when nothing is typed
     * and filtered as the user types. Dropped when the user lacks the
     * permission or the route does not exist.
     *
     * @var list<array{label: string, route: string, icon: string, permission?: string, query?: array<string, string>, order?: int}>
     */
    public array $actions = [];

    /**
     * Shortest query that is searched.
     */
    public int $minLength = 2;

    /**
     * Longer queries are cut to this length.
     */
    public int $maxLength = 100;

    /**
     * Most results of one provider in the palette.
     */
    public int $perGroup = 5;

    /**
     * Most results of one provider on the full results page.
     */
    public int $perGroupPage = 20;
}
