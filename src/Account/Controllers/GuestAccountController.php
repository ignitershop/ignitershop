<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Services\GuestAccountService;
use IgniterShop\Checkout\Libraries\Terms;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Users\Libraries\PasswordlessAccount;

/**
 * An account for a guest who ordered, from the order page: ask for a link
 * (request), open it and read what an account is (confirm), then create it
 * (create). Every step is behind a signed URL of the order, so the order's
 * public id alone opens nothing; creating needs a click on the link that
 * went to the order's own address.
 */
class GuestAccountController extends BaseController
{
    /**
     * POST orders/{public id}/account-link, from the order page. The answer
     * is the same whatever the order's state: a mail goes out only when an
     * account can be created for the address, and the page does not say.
     */
    public function request(string $publicId): ResponseInterface|string
    {
        $order = $this->order($publicId);

        if (! $order instanceof Order) {
            return $order;
        }

        $service = new GuestAccountService();

        if (! $service->clientAllowed($this->request->getIPAddress())) {
            return $this->page('sent', ['notice' => lang('Account.guest.tooMany')]);
        }

        $service->sendLink($order, $this->request->getIPAddress(), $this->request instanceof IncomingRequest ? (string) $this->request->getUserAgent() : '');

        return $this->page('sent');
    }

    /**
     * GET orders/{public id}/account, the link in the mail. Shows the notice
     * and the button; it creates nothing, so a mail scanner opening the link
     * does no harm.
     */
    public function confirm(string $publicId, string $binding): ResponseInterface|string
    {
        $order = $this->order($publicId, $binding);

        if (! $order instanceof Order) {
            return $order;
        }

        return match ((new GuestAccountService())->stateFor($order)) {
            GuestAccountService::OFFER   => $this->confirmPage($order),
            GuestAccountService::SIGN_IN => $this->page('signIn'),
            default                      => $this->invalid(),
        };
    }

    /**
     * POST orders/{public id}/account: creates the account, signs the new
     * user in and sends them to their orders. A link used before, or for an
     * address that has an account by now, creates nothing and signs nobody in.
     */
    public function create(string $publicId, string $binding): RedirectResponse|ResponseInterface|string
    {
        // Someone signed in does not need an account; the session is not swapped
        if (auth()->loggedIn()) {
            return redirect()->to(url_to('account'))->with('message', lang('Account.guest.alreadySignedIn'));
        }

        $order = $this->order($publicId, $binding);

        if (! $order instanceof Order) {
            return $order;
        }

        $service = new GuestAccountService();

        if (! $service->clientAllowed($this->request->getIPAddress(), 'create')) {
            return $this->page('invalid', ['notice' => lang('Account.guest.tooMany')]);
        }

        $state = $service->stateFor($order);

        if ($state === GuestAccountService::SIGN_IN) {
            return $this->page('signIn');
        }

        $user = $state === GuestAccountService::OFFER ? $service->createFor($order, $this->request->getIPAddress(), $this->request instanceof IncomingRequest ? (string) $this->request->getUserAgent() : '') : null;

        if (! $user instanceof User) {
            return $this->invalid();
        }

        // A fresh login: nothing pending from earlier in this browser carries over
        session()->remove(setting('Auth.sessionConfig')['field']);
        session()->regenerate(true);
        auth()->login($user);
        PasswordlessAccount::addressProven($user);

        return redirect()->to(url_to('account-orders'))->with('message', lang('Account.guest.created'));
    }

    /**
     * The order behind a signed URL of this route: a valid signature gives
     * the order, an expired one, or one made for another address or customer
     * than the order has now, the "link no longer works" page, anything else
     * (and an order that does not exist) a 404.
     */
    private function order(string $publicId, ?string $binding = null): Order|ResponseInterface
    {
        $order = model(OrderModel::class, false)->findByPublicId($publicId);
        $check = $order instanceof Order && $this->request instanceof IncomingRequest
            ? (new OrderLinks())->check($this->request)
            : OrderLinks::INVALID;

        if ($check === OrderLinks::EXPIRED && $order instanceof Order) {
            return $this->invalid();
        }

        if (! $order instanceof Order || $check !== OrderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        // The link was made for the address and customer the order has now
        if ($binding !== null && ! (new GuestAccountService())->bindingMatches($order, $binding)) {
            return $this->invalid();
        }

        return $order;
    }

    private function confirmPage(Order $order): string
    {
        $query  = $this->request->getGet();
        $action = site_url($this->request->getPath()) . ($query === [] ? '' : '?' . http_build_query($query));
        $count  = model(OrderModel::class, false)->where('customer_id', $order->customer_id)->countAllResults();

        return $this->page('confirm', [
            'email'      => CustomerModel::normaliseEmail($order->email),
            'orders'     => max(1, $count),
            'action'     => $action,
            'privacyUrl' => (new Terms())->pageUrl('privacy', $this->request->getLocale()),
        ]);
    }

    private function invalid(): ResponseInterface
    {
        return $this->response->setStatusCode(410)->setBody($this->page('invalid'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $page, array $data = []): string
    {
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')->setHeader('Referrer-Policy', 'no-referrer');

        return view('IgniterShop\Account\Views\Shop\guest_account', $data + [
            'page'       => $page,
            'notice'     => null,
            'email'      => null,
            'orders'     => 0,
            'action'     => null,
            'privacyUrl' => null,
        ], ['saveData' => false]);
    }
}
