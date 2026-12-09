<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Contracts\InquiryLineProviderInterface;
use IgniterShop\Cart\Libraries\NoDiscount;
use IgniterShop\Shop\Contracts\ProductSummaryProviderInterface;

class Cart extends BaseConfig
{
    /**
     * Name of the cookie holding the cart's public id (ULID).
     */
    public string $cookieName = 'cart';

    /**
     * Days an untouched cart without an order is kept: the lifetime of the
     * cookie and the age `cart:prune` deletes at.
     */
    public int $lifetimeDays = 90;

    /**
     * The discount step of CartCalculator.
     *
     * @var class-string<DiscountProviderInterface>
     */
    public string $discountProvider = NoDiscount::class;

    /**
     * Coupon codes a visitor may try per window, counted per IP address
     * and per session, so codes cannot be guessed by brute force.
     */
    public int $couponAttempts = 10;

    /**
     * The window of $couponAttempts, in seconds.
     */
    public int $couponAttemptSeconds = 600;

    /**
     * Cart item changes (add, quantity change, remove) a visitor may make
     * per window, counted per IP address and per session. Above it the
     * cart answers 429 Too Many Requests.
     */
    public int $itemChanges = 30;

    /**
     * The window of $itemChanges, in seconds.
     */
    public int $itemChangeSeconds = 60;

    /**
     * Prices made-to-measure quote lines (cart_items.inquiry_id). Without
     * one such lines are shown as unavailable.
     *
     * @var class-string<InquiryLineProviderInterface>|null
     */
    public ?string $inquiryLineProvider = null;

    /**
     * Photos and links of the cart's lines. The Shop domain sets its
     * storefront catalogue here from its Registrar; without one the lines
     * show neither.
     *
     * @var class-string<ProductSummaryProviderInterface>|null
     */
    public ?string $productSummaryProvider = null;
}
