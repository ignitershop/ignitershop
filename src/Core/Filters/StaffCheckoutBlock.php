<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Libraries\StaffAccount;
use Override;

/**
 * Staff do not buy from their staff account: a signed-in staff member who
 * opens the checkout is sent back to the cart with a note to use a
 * customer account with another e-mail. Adding to the cart stays open, so
 * a staff member can still check a product page and the cart. A guest, or a
 * customer, passes.
 *
 * @internal
 */
final class StaffCheckoutBlock implements FilterInterface
{
    /**
     * @return ResponseInterface|null
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! StaffAccount::is(auth()->user()) || ! is_string(route_to('cart'))) {
            return null;
        }

        return redirect()->route('cart')->with('error', lang('App.staffCheckout'));
    }

    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
