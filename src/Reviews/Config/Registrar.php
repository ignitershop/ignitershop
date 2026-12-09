<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Config;

use IgniterShop\Reviews\Filters\ReviewThrottle;
use IgniterShop\Reviews\Jobs\ReviewRequestJob;
use IgniterShop\Reviews\Libraries\RatingProvider;
use IgniterShop\Reviews\Libraries\ReviewRequestMailer;

/**
 * Wires the domain into the others: the storefront's rating provider, the
 * submit throttle, the request e-mail job and the admin menu. Only filter
 * aliases and lists are returned, so the app's values stay.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{ratingProviders: list<class-string>}
     */
    public static function Shop(): array
    {
        return ['ratingProviders' => [RatingProvider::class]];
    }

    /**
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return ['aliases' => ['review-throttle' => ReviewThrottle::class]];
    }

    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return ['jobHandlers' => [ReviewRequestMailer::JOB => ReviewRequestJob::class]];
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
                    'label'      => 'Reviews.admin.menu',
                    'route'      => 'admin-reviews',
                    'icon'       => 'star',
                    'permission' => 'reviews.manage',
                    'match'      => 'admin/reviews*',
                    'order'      => 35,
                ],
            ],
        ];
    }
}
