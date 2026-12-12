<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Override;

/**
 * Staff have no customer account: a signed-in user who may open the admin
 * and asks for an `account*` page (a bookmark, an e-mail link) is sent to
 * their profile in the admin, with a note that explains it. It goes after
 * `session`, so a guest is still sent to sign in first.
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
}
