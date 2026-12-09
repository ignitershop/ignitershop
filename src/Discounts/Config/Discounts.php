<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Discounts\Contracts\StackingPolicyInterface;
use IgniterShop\Discounts\Libraries\BestSingleDiscount;

class Discounts extends BaseConfig
{
    /**
     * Decides which of the discounts a cart qualifies for apply together.
     * The default applies one: a valid coupon, otherwise the automatic
     * discount worth the most.
     *
     * @var class-string<StackingPolicyInterface>
     */
    public string $stackingPolicy = BestSingleDiscount::class;

    /**
     * Whether made-to-measure quote lines (cart_items.inquiry_id) can be
     * discounted. Their price was negotiated, so they are left out by default.
     */
    public bool $discountMadeToMeasure = false;

    /**
     * Whether cancelling an order gives its discount uses back, so a
     * cancelled order does not count against usage limits.
     */
    public bool $releaseOnCancel = true;

    /**
     * Rows per page in the admin list.
     */
    public int $perPage = 25;
}
