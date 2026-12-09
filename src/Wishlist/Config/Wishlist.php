<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Shop\Contracts\ProductSummaryProviderInterface;
use IgniterShop\Wishlist\Services\WishlistSettings;

/**
 * Wishlists ("Obľúbené"). See docs/wishlist.md.
 *
 * Override in .env with the `wishlist.` prefix, e.g.
 * `wishlist.maxItems = 50`. What the shop owner tunes (guests, list size)
 * is set in the admin (Marketing › Wishlists › Settings) and applied by
 * current().
 */
class Wishlist extends BaseConfig
{
    /**
     * Whether visitors without an account can keep a wishlist (in a
     * cookie). Without it the heart asks them to sign in.
     */
    public bool $guestsEnabled = true;

    /**
     * Products one list may hold.
     */
    public int $maxItems = 100;

    /**
     * Name of the cookie holding a guest list's public id (ULID).
     */
    public string $cookieName = 'wishlist';

    /**
     * Days an untouched guest list is kept: the lifetime of the cookie and
     * the age `wishlist:prune` deletes at. Lists of accounts are kept
     * until the account is deleted.
     */
    public int $lifetimeDays = 180;

    /**
     * Wishlist changes a visitor may make per window, counted per IP
     * address and per session. Above it the toggle answers 429.
     */
    public int $changes = 30;

    /**
     * The window of $changes, in seconds.
     */
    public int $changeSeconds = 60;

    /**
     * Products per page of the admin ranking.
     */
    public int $adminPerPage = 25;

    /**
     * Periods (days) offered by the admin ranking; 0 is "all time".
     *
     * @var list<int>
     */
    public array $periods = [30, 90, 365, 0];

    /**
     * Prefix of the coupon codes generated for offers.
     */
    public string $couponPrefix = 'FAV';

    /**
     * Queue of the offer e-mails. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * What the list page shows of each product (name, link, photo,
     * price). The Shop domain sets its storefront catalogue here from its
     * Registrar; without one the page lists nothing.
     *
     * @var class-string<ProductSummaryProviderInterface>|null
     */
    public ?string $productSummaryProvider = null;

    /**
     * The defaults above with what the admin set (codeigniter4/settings,
     * Services\WishlistSettings) on top. Everything that reads the tunable
     * values reads this.
     */
    public static function current(): self
    {
        $config = clone config(self::class);

        foreach (WishlistSettings::FIELDS as $field) {
            $value = setting('Wishlist.' . $field);

            if ($value === null || $value === '') {
                continue;
            }

            $config->{$field} = is_bool($config->{$field}) ? in_array($value, [true, 1, '1', 'true'], true) : (int) $value;
        }

        return $config;
    }
}
