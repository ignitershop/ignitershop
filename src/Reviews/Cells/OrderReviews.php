<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Cells;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Reviews\Services\ReviewService;

/**
 * The "Review" link next to a sent order in the customer's account. The
 * Account domain renders it by name with view_cell(). The owner opens the review page without a signed link.
 *
 * @internal
 */
final class OrderReviews
{
    /**
     * @param array{order: Order} $params
     */
    public function account(array $params): string
    {
        $order = $params['order'];

        if (! ReviewService::canReview($order)) {
            return '';
        }

        return '<a href="' . esc(url_to('review-order', $order->public_id), 'attr') . '" class="underline underline-offset-4" data-review-link>'
            . esc(lang('Reviews.account.review')) . '</a>';
    }
}
