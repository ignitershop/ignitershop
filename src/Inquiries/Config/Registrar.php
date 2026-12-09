<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Config;

use IgniterShop\Inquiries\Filters\InquiryThrottle;
use IgniterShop\Inquiries\Jobs\InquiryMailJob;
use IgniterShop\Inquiries\Libraries\InquiryCartLines;
use IgniterShop\Inquiries\Libraries\InquiryMailer;
use IgniterShop\Inquiries\Libraries\InquirySearchProvider;

/**
 * The domain's filter alias, queue job, the pricing of quote lines in the
 * cart, the admin menu entry and search provider. The request types, their
 * forms and calls to action come from packages. Only `aliases` is returned
 * for Filters, never `globals` or `filters`; keyed arrays are merged into
 * the defaults and lists appended.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'inquiries-throttle' => InquiryThrottle::class,
            ],
        ];
    }

    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return [
            'jobHandlers' => [
                InquiryMailer::JOB => InquiryMailJob::class,
            ],
        ];
    }

    /**
     * @return array{inquiryLineProvider: class-string}
     */
    public static function Cart(): array
    {
        return [
            'inquiryLineProvider' => InquiryCartLines::class,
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
                    'label'      => 'Inquiries.admin.nav',
                    'route'      => 'admin-inquiries',
                    'icon'       => 'ruler-measure',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/inquiries*',
                    'order'      => 30,
                ],
            ],
        ];
    }

    /**
     * Requests in the admin search, see IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => InquirySearchProvider::class, 'order' => 40]],
        ];
    }
}
