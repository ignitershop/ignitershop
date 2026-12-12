<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Libraries\CartCookie;
use IgniterShop\Cart\Libraries\CartReminderLinks;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\ReminderOptouts;
use IgniterShop\Core\Controllers\BaseController;

/**
 * The two links of a cart reminder e-mail (CartReminderLinks). Both need a
 * valid signature; the cart's public id or the address hash alone open
 * nothing.
 *
 * - restore: points the cart cookie at the reminded cart and opens the cart
 *   page. A cart that became an order, or a link past its expiry, is
 *   refused with a message. A cart that belongs to an account needs that
 *   account signed in.
 * - unsubscribe: GET shows a confirmation button, POST records the opt-out.
 *   Mail clients POST straight to it (List-Unsubscribe-Post, RFC 8058),
 *   which is why the route has no CSRF check.
 */
class CartReminderController extends BaseController
{
    /**
     * GET cart/restore/{public id}?expires=…&signature=…
     */
    public function restore(string $publicId): RedirectResponse
    {
        $state = $this->checkSignature();
        $cart  = model(CartModel::class, false)->where('public_id', $publicId)->first();

        if (! $cart instanceof Cart || $state === CartReminderLinks::INVALID) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($cart->isOrdered()) {
            return $this->toCart(['reminder' => lang('Cart.reminder.ordered')]);
        }

        if ($state === CartReminderLinks::EXPIRED) {
            return $this->toCart(['reminder' => lang('Cart.reminder.linkExpired')]);
        }

        $userId = auth()->id();

        if ($cart->user_id !== null && $userId !== null && (int) $userId !== $cart->user_id) {
            return $this->toCart(['reminder' => lang('Cart.reminder.otherAccount')]);
        }

        (new CartCookie())->write($cart->public_id);

        // An account's cart only shows to that account; after the login
        // CartService::handleLogin() picks it up from the cookie.
        if ($cart->user_id !== null && $userId === null) {
            return redirect()->route('login')->with('message', lang('Cart.reminder.signIn'))->withCookies();
        }

        return redirect()->to(url_to('cart'))->with('message', lang('Cart.reminder.restored'))->withCookies();
    }

    /**
     * GET cart/unsubscribe/{hash}?signature=…
     */
    public function unsubscribe(string $hash): string
    {
        $action = (string) $this->request->getUri();
        $this->assertSigned();

        return view('IgniterShop\Cart\Views\Shop\unsubscribe', [
            'action' => $action,
            'done'   => (new ReminderOptouts())->hasHash($hash),
        ]);
    }

    /**
     * POST cart/unsubscribe/{hash}?signature=…, from the confirmation page
     * or a mail client's one-click unsubscribe.
     */
    public function confirmUnsubscribe(string $hash): string
    {
        $this->assertSigned();

        (new ReminderOptouts())->optOut($hash);

        return view('IgniterShop\Cart\Views\Shop\unsubscribe', [
            'action' => '',
            'done'   => true,
        ]);
    }

    private function checkSignature(): string
    {
        $state = $this->request instanceof IncomingRequest ? (new CartReminderLinks())->check($this->request) : CartReminderLinks::INVALID;

        // The signed URL must not end up in a search index; the global
        // Referrer-Policy (same-origin) keeps it from other sites.
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');

        return $state;
    }

    /**
     * The unsubscribe link never expires; anything but a valid signature is
     * a 404.
     */
    private function assertSigned(): void
    {
        if ($this->checkSignature() !== CartReminderLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * @param array<string, string> $errors
     */
    private function toCart(array $errors): RedirectResponse
    {
        return redirect()->to(url_to('cart'))->with('errors', $errors);
    }
}
