<?php

declare(strict_types=1);

namespace IgniterShop\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Override;

/**
 * Shield's force-reset filter, minus its assumption that every user has an
 * e-mail/password identity: Resettable::requiresPasswordReset() reads
 * `force_reset` from that identity and fails on null when there is none.
 * A user without one has no password to reset, so there is nothing to do.
 *
 * @internal
 */
final class ForcePasswordReset implements FilterInterface
{
    /**
     * @return ResponseInterface|null
     */
    #[Override]
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $auth = auth('session');

        if (! $auth->loggedIn()) {
            return null;
        }

        $identity = model(UserIdentityModel::class)->getIdentityByType($auth->user(), Session::ID_TYPE_EMAIL_PASSWORD);

        if ($identity !== null && (bool) $identity->force_reset) {
            return redirect()->to(config('Auth')->forcePasswordResetRedirect());
        }

        return null;
    }

    #[Override]
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
