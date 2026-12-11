<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Page slots: named places in a domain's view where other domains render
 * their own cells, so the page never names them. The host view calls
 * `slot('orders.admin.show', ['order' => $order])`; every cell registered
 * for that slot is rendered with view_cell() and these parameters, sorted
 * by `order` (IgniterShop\Core\Libraries\SlotRenderer).
 *
 * A domain registers its cells from its Config/Registrar.php; `cells` is
 * a list, so the entries are appended:
 *
 *     public static function Slots(): array
 *     {
 *         return ['cells' => [[
 *             'slot'  => 'orders.admin.show',
 *             'cell'  => OrderInvoices::class . '::admin',
 *             'order' => 10,
 *         ]]];
 *     }
 *
 * The slots of the platform and their parameters are listed in
 * docs/slots.md.
 */
class Slots extends BaseConfig
{
    /**
     * @var list<array{slot: string, cell: string, order?: int}>
     */
    public array $cells = [];

    /**
     * Cells to leave out, as `Class::method` (the class name is matched
     * without regard to case or a leading backslash). The registered lists
     * are appended, so this is how an installation switches a platform
     * cell off: its `app/Config/Registrar.php` returns the list from
     * `Slots()`, `['disabled' => [AccountWishlist::class . '::dashboard']]`.
     * `.env` cannot add list entries.
     *
     * @var list<string>
     */
    public array $disabled = [];
}
