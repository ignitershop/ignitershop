<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Core\Libraries\StaffAccount;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Entities\Wishlist;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Libraries\WishlistCookie;
use IgniterShop\Wishlist\Models\WishlistItemModel;
use IgniterShop\Wishlist\Models\WishlistModel;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * The visitor's wishlist and every change to it.
 *
 * A signed-in visitor's list is the one of their account; a guest's is
 * found through a cookie holding its ULID and created lazily on the first
 * save (only while Wishlist::$guestsEnabled). A guest list is merged into
 * the account's list on login (Config/Events.php).
 *
 * Fires `wishlist.changed` (product id, saved: bool, user id or null)
 * after every change, so other domains can react.
 *
 * @internal
 */
final class WishlistService
{
    /**
     * Product ids of the current visitor's list, per request (keyed by the
     * request object), so a page of product cards asks the database once.
     *
     * @var array<int, list<int>>
     */
    private static array $savedCache = [];

    private readonly WishlistModel $wishlists;
    private readonly WishlistItemModel $items;
    private readonly WishlistCookie $cookie;
    private readonly WishlistConfig $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    public function __construct(
        ?WishlistModel $wishlists = null,
        ?WishlistItemModel $items = null,
        ?WishlistCookie $cookie = null,
        ?WishlistConfig $config = null,
    ) {
        $this->wishlists = $wishlists ?? model(WishlistModel::class, false);
        $this->items     = $items ?? model(WishlistItemModel::class, false);
        $this->config    = $config ?? WishlistConfig::current();
        $this->cookie    = $cookie ?? new WishlistCookie($this->config);
        $this->db        = db_connect();
    }

    /**
     * Whether the current visitor may keep a list: signed in, or guests
     * are allowed.
     */
    public function isAvailable(): bool
    {
        return $this->currentUserId() !== null || $this->config->guestsEnabled;
    }

    /**
     * The visitor's list, or null when they have none yet. Never creates one.
     *
     * A list that belongs to an account is only returned to that account
     * while signed in, so a cookie left on a shared computer shows nothing.
     */
    public function current(): ?Wishlist
    {
        $userId = $this->currentUserId();

        if ($userId !== null) {
            return $this->wishlists->findForUser($userId);
        }

        if (! $this->config->guestsEnabled) {
            return null;
        }

        $publicId = $this->cookie->read();
        $wishlist = $publicId === null ? null : $this->wishlists->findByPublicId($publicId);

        return $wishlist instanceof Wishlist && $wishlist->user_id === null ? $wishlist : null;
    }

    /**
     * The visitor's list, created (and for a guest its cookie set) when
     * there is none.
     *
     * @throws WishlistException when guests may not keep a list
     */
    public function currentOrCreate(): Wishlist
    {
        $wishlist = $this->current();

        if ($wishlist instanceof Wishlist) {
            return $wishlist;
        }

        $userId = $this->currentUserId();

        if ($userId === null && ! $this->config->guestsEnabled) {
            throw WishlistException::forGuestsDisabled();
        }

        $wishlist = $this->create($userId);

        if ($userId === null) {
            $this->cookie->write($wishlist->public_id);
        }

        return $wishlist;
    }

    /**
     * A new, empty list with a fresh ULID.
     */
    public function create(?int $userId = null): Wishlist
    {
        $id = $this->wishlists->insert([
            'public_id' => (new Uuid())->ulid()->toBase32(),
            'user_id'   => $userId,
            'locale'    => $this->locale(),
        ]);

        if ($id === false) {
            throw WishlistException::withErrors($this->wishlists->errors());
        }

        return $this->reload((int) $id);
    }

    /**
     * Product ids on the visitor's list, newest first. Cached for the
     * request; every change clears the cache.
     *
     * @return list<int>
     */
    public function savedProductIds(): array
    {
        $key = spl_object_id(service('request'));

        if (! array_key_exists($key, self::$savedCache)) {
            $wishlist = $this->current();
            // Keep only this request's entry
            self::$savedCache = [$key => $wishlist instanceof Wishlist ? $this->items->productIds($wishlist->id) : []];
        }

        return self::$savedCache[$key];
    }

    public function isSaved(int $productId): bool
    {
        return in_array($productId, $this->savedProductIds(), true);
    }

    /**
     * Number of products on the visitor's list. Never creates a list.
     */
    public function count(): int
    {
        return count($this->savedProductIds());
    }

    /**
     * Saves the product when it is not on the visitor's list, removes it
     * when it is.
     *
     * @return bool whether the product is saved now
     *
     * @throws WishlistException
     */
    public function toggle(int $productId, ?int $variantId = null): bool
    {
        $wishlist = $this->current();

        if ($wishlist instanceof Wishlist && $this->items->holds($wishlist->id, $productId)) {
            $this->remove($wishlist, $productId);

            return false;
        }

        $this->add($this->currentOrCreate(), $productId, $variantId);

        return true;
    }

    /**
     * Saves a product (with the variant looked at, if any). A product
     * already on the list keeps its place and gets the new variant.
     *
     * @throws WishlistException when the product cannot be saved or the list is full
     */
    public function add(Wishlist $wishlist, int $productId, ?int $variantId = null): void
    {
        $this->assertSavable($productId);
        $variantId = $variantId !== null && $this->variantBelongs($variantId, $productId) ? $variantId : null;

        if ($this->items->holds($wishlist->id, $productId)) {
            $this->items->builder()->where('wishlist_id', $wishlist->id)->where('product_id', $productId)->update(['variant_id' => $variantId]);
        } else {
            if ($this->items->countFor($wishlist->id) >= $this->config->maxItems) {
                throw WishlistException::forFull($this->config->maxItems);
            }

            if ($this->items->insert(['wishlist_id' => $wishlist->id, 'product_id' => $productId, 'variant_id' => $variantId]) === false) {
                throw WishlistException::withErrors($this->items->errors());
            }
        }

        $this->touch($wishlist);
        $this->changed($productId, true, $wishlist->user_id);
    }

    public function remove(Wishlist $wishlist, int $productId): void
    {
        $this->items->builder()->where('wishlist_id', $wishlist->id)->where('product_id', $productId)->delete();

        if ($this->db->affectedRows() > 0) {
            $this->touch($wishlist);
            $this->changed($productId, false, $wishlist->user_id);
        }
    }

    /**
     * On login: merges the guest list from the cookie into the account's
     * list and forgets the cookie.
     */
    public function handleLogin(User $user): void
    {
        // A staff account never takes over a guest list: staff and customer accounts are kept apart.
        if ($user->id === null) {
            return;
        }

        if (StaffAccount::is($user)) {
            $this->cookie->forget();

            return;
        }

        $publicId = $this->cookie->read();

        if ($publicId === null) {
            return;
        }

        $guest = $this->wishlists->findByPublicId($publicId);

        // A cookie for another account's list is ignored, never merged.
        if ($guest instanceof Wishlist && $guest->user_id === null) {
            $this->mergeIntoUser((int) $user->id, $guest);
        }

        $this->cookie->forget();
    }

    /**
     * Moves a guest list into the account's list and returns the account's
     * list. Without one the guest list simply becomes the account's.
     * Otherwise products not on it yet are added (up to maxItems) and the
     * guest list is deleted.
     */
    public function mergeIntoUser(int $userId, Wishlist $guest): Wishlist
    {
        if ($guest->user_id !== null) {
            return $guest;
        }

        $userList = $this->wishlists->findForUser($userId);

        if (! $userList instanceof Wishlist) {
            $this->wishlists->update($guest->id, ['user_id' => $userId]);
            self::clearCache();

            return $this->reload($guest->id);
        }

        $this->transaction(function () use ($guest, $userList): void {
            $have  = $this->items->productIds($userList->id);
            $space = $this->config->maxItems - count($have);
            $rows  = $this->items->builder()->where('wishlist_id', $guest->id)->orderBy('id', 'ASC')->get()->getResultArray();

            foreach ($rows as $row) {
                if ($space < 1) {
                    break;
                }

                if (in_array((int) $row['product_id'], $have, true)) {
                    continue;
                }

                // Moved as they are: the date they were saved counts for the insights
                $this->items->builder()->where('id', $row['id'])->update(['wishlist_id' => $userList->id]);
                $space--;
            }

            $this->wishlists->delete($guest->id);
            $this->touch($userList);
        });

        self::clearCache();

        return $this->reload($userList->id);
    }

    /**
     * Deletes guest lists nobody touched for the configured number of days.
     * Their items go with them; lists of accounts are kept.
     *
     * @return int number of lists deleted
     */
    public function prune(?int $days = null): int
    {
        $days ??= $this->config->lifetimeDays;

        $this->db->table('wishlists')
            ->where('user_id')
            ->where('updated_at <', Time::now()->subDays($days)->toDateTimeString())
            ->delete();

        return $this->db->affectedRows();
    }

    /**
     * Forgets the cached product ids of the visitor's list.
     */
    public static function clearCache(): void
    {
        self::$savedCache = [];
    }

    /**
     * @throws WishlistException
     */
    private function assertSavable(int $productId): void
    {
        $exists = $this->db->table('products')
            ->where('id', $productId)
            ->where('status', ProductStatus::Active->value)
            ->where('deleted_at')
            ->countAllResults() > 0;

        if (! $exists) {
            throw WishlistException::forProductUnavailable();
        }
    }

    private function variantBelongs(int $variantId, int $productId): bool
    {
        return $this->db->table('product_variants')
            ->where('id', $variantId)
            ->where('product_id', $productId)
            ->where('deleted_at')
            ->countAllResults() > 0;
    }

    private function changed(int $productId, bool $saved, ?int $userId): void
    {
        self::clearCache();
        Events::trigger('wishlist.changed', $productId, $saved, $userId);
    }

    /**
     * Marks the list as used now (keeps a guest list from being pruned)
     * and remembers the language for e-mails.
     */
    private function touch(Wishlist $wishlist): void
    {
        $this->db->table('wishlists')
            ->where('id', $wishlist->id)
            ->update(['updated_at' => Time::now()->toDateTimeString(), 'locale' => $this->locale()]);
    }

    private function locale(): string
    {
        return service('request')->getLocale();
    }

    private function reload(int $id): Wishlist
    {
        $wishlist = $this->wishlists->find($id);
        assert($wishlist instanceof Wishlist);

        return $wishlist;
    }

    private function currentUserId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param Closure(): void $callback
     */
    private function transaction(Closure $callback): void
    {
        $this->db->transException(true)->transBegin();

        try {
            $callback();
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            $this->db->transException(false);
        }
    }
}
