<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Config;

use IgniterShop\Invoices\Cells\CustomerInvoices;
use IgniterShop\Invoices\Cells\OrderInvoices;
use IgniterShop\Invoices\Jobs\InvoiceMailJob;
use IgniterShop\Invoices\Libraries\InvoiceMailer;
use IgniterShop\Invoices\Libraries\InvoiceSearchProvider;

/**
 * Registers the domain's queue job. `jobHandlers` is a keyed array, so it
 * is merged into the package default instead of replacing it.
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
                InvoiceMailer::JOB => InvoiceMailJob::class,
            ],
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
                    'section'    => 'sales',
                    'label'      => 'Invoices.admin.title',
                    'route'      => 'admin-invoices',
                    'icon'       => 'file-invoice',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/invoices*',
                    'order'      => 60,
                ],
            ],
        ];
    }

    /**
     * The documents on the order pages and the invoices card of the admin
     * customer detail, see IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'orders.admin.show', 'cell' => OrderInvoices::class . '::admin', 'order' => 10],
                ['slot' => 'orders.shop.show', 'cell' => OrderInvoices::class . '::shop', 'order' => 10],
                ['slot' => 'customers.admin.show', 'cell' => CustomerInvoices::class . '::admin', 'order' => 20],
            ],
        ];
    }

    /**
     * Invoices and credit notes in the admin search, see
     * IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => InvoiceSearchProvider::class, 'order' => 60]],
        ];
    }
}
