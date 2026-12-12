<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\ShopLocales;
use Override;

/**
 * Staff have no customer account: a signed-in user who may open the admin
 * and asks for an `account*` page (a bookmark, an e-mail link) is sent to
 * their profile in the admin, with a note that explains it. It goes after
 * `session`, so a guest is still sent to sign in first.
 *
 * The order pages (`account/orders*`) stay open: they belong to whoever
 * placed the order, so a staff member's own past or pay-later orders remain
 * reachable. Other people's orders are not shown there, the pages are scoped
 * to the signed-in user's own customer. A staff member gets no customer row
 * from opening them (staff and customer accounts are kept apart), so without
 * one linked earlier the list is empty and an order is a 404.
 *
 * @internal
 */
final class StaffAccountRedirect implements FilterInterface
{
    /**
     * @return ResponseInterface|null
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = auth()->user();

        if ($request instanceof IncomingRequest && self::isOrderPage($request)) {
            return null;
        }

        if ($user === null || ! $user->can('admin.access') || ! is_string(route_to('admin-profile'))) {
            return null;
        }

        return redirect()->route('admin-profile')->with('message', lang('App.staffAccount'));
    }

    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /**
     * Whether the path is `account/orders` or `account/orders/{ulid}`, with or without a language prefix.
     */
    private static function isOrderPage(IncomingRequest $request): bool
    {
        $segments = array_values(array_filter(explode('/', trim($request->getPath(), '/')), static fn (string $s): bool => $s !== ''));

        if (isset($segments[0]) && in_array($segments[0], ShopLocales::prefixed(), true)) {
            array_shift($segments);
        }

        if (($segments[0] ?? '') !== 'account' || ($segments[1] ?? '') !== 'orders') {
            return false;
        }

        // The list, or one order by its ULID; anything else (`..`, more segments) is not an order page
        return count($segments) === 2 || (count($segments) === 3 && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $segments[2]) === 1);
    }
}
