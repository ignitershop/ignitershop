<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Exceptions\CartItemNotFoundException;
use IgniterShop\Cart\Libraries\CartThrottle;
use IgniterShop\Cart\Libraries\CouponThrottle;
use IgniterShop\Cart\Libraries\StockPolicy;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Data\FreeShippingProgress;
use IgniterShop\Shipping\Services\ShippingService;
use IgniterShop\Shop\Contracts\ProductSummaryProviderInterface;
use IgniterShop\Shop\ViewModels\ProductSummary;
use Michalsn\CodeIgniterHtmx\HTTP\Response as HtmxResponse;

/**
 * The storefront cart page and the forms that change it.
 *
 * Every change works as a plain POST that redirects back to the cart, and
 * through htmx, which gets the re-rendered cart partial instead.
 */
class CartController extends BaseController
{
    private const string VIEW_PAGE     = 'IgniterShop\Cart\Views\Shop\index';
    private const string VIEW_CART     = 'IgniterShop\Cart\Views\Shop\_cart';
    private const string VIEW_ADDED    = 'IgniterShop\Cart\Views\Shop\_added';
    private const string QUANTITY_RULE = 'is_natural_no_zero|less_than_equal_to[' . StockPolicy::MAX_QUANTITY . ']';

    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    private ?CartService $carts = null;

    public function index(): string
    {
        return view(self::VIEW_PAGE, $this->viewData($this->service()->current()));
    }

    /**
     * Number of items in the current cart, as plain text. The storefront
     * header badge reloads it on the `cart-updated` event. Never creates a cart.
     */
    public function count(): string
    {
        $service = $this->service();
        $cart    = $service->current();
        $count   = 0;

        if ($cart instanceof Cart) {
            foreach ($service->items($cart) as $item) {
                $count += (int) $item->quantity;
            }
        }

        $this->response->setHeader('Cache-Control', 'no-store')->setContentType('text/plain');

        return (string) $count;
    }

    /**
     * POST cart/items (variant_id, quantity). Product pages post here.
     */
    public function add(): ResponseInterface|string
    {
        if (! $this->allowItemChange()) {
            return $this->throttled(self::VIEW_ADDED);
        }

        $data = $this->input([
            'variant_id' => ['label' => 'Cart.fields.variant_id', 'rules' => 'required|is_natural_no_zero'],
            'quantity'   => ['label' => 'Cart.fields.quantity', 'rules' => 'permit_empty|' . self::QUANTITY_RULE],
        ]);

        $errors = $data === null ? $this->validationErrors() : [];

        if ($data !== null) {
            $quantity = (string) ($data['quantity'] ?? '');

            try {
                $this->service()->addItem(
                    $this->service()->currentOrCreate(),
                    (int) $data['variant_id'],
                    $quantity === '' ? 1 : (int) $quantity,
                );
            } catch (CartException $e) {
                $errors = $e->getErrors();
            }
        }

        if ($this->wantsFragment()) {
            if ($errors === []) {
                $this->triggerCartUpdated();
            }

            return view(self::VIEW_ADDED, [
                'message' => $errors === [] ? lang('Cart.added') : null,
                'errors'  => $errors,
            ]);
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors)->withCookies();
        }

        return redirect()->to(url_to('cart'))->with('message', lang('Cart.added'))->withCookies();
    }

    /**
     * POST cart/items/{id} (quantity).
     */
    public function update(string $itemId): ResponseInterface|string
    {
        if (! $this->allowItemChange()) {
            return $this->throttled(self::VIEW_CART);
        }

        $cart = $this->cartOrNotFound();
        $data = $this->input(['quantity' => ['label' => 'Cart.fields.quantity', 'rules' => 'required|' . self::QUANTITY_RULE]]);

        return $this->change($cart, lang('Cart.updated'), $data, function (Cart $cart, array $data) use ($itemId): void {
            $this->service()->updateItem($cart, (int) $itemId, (int) $data['quantity']);
        });
    }

    /**
     * POST cart/items/{id}/remove.
     */
    public function remove(string $itemId): ResponseInterface|string
    {
        if (! $this->allowItemChange()) {
            return $this->throttled(self::VIEW_CART);
        }

        $cart = $this->cartOrNotFound();

        return $this->change($cart, lang('Cart.removed'), [], function (Cart $cart) use ($itemId): void {
            $this->service()->removeItem($cart, (int) $itemId);
        });
    }

    /**
     * POST cart/clear: empties the cart.
     */
    public function clear(): ResponseInterface|string
    {
        if (! $this->allowItemChange()) {
            return $this->throttled(self::VIEW_CART);
        }

        $cart = $this->cartOrNotFound();

        return $this->change($cart, lang('Cart.cleared'), [], function (Cart $cart): void {
            $this->service()->clear($cart);
        });
    }

    /**
     * POST cart/shipping (shipping_method_code).
     */
    public function shipping(): ResponseInterface|string
    {
        $cart = $this->cartOrNotFound();
        $data = $this->input(['shipping_method_code' => ['label' => 'Cart.fields.shipping_method_code', 'rules' => 'required|max_length[64]|alpha_dash']]);

        return $this->change($cart, lang('Cart.shippingSet'), $data, function (Cart $cart, array $data): ?string {
            $updated = $this->service()->setShippingMethod($cart, (string) $data['shipping_method_code']);

            if ($cart->payment_method_code === null || $updated->payment_method_code !== null) {
                return null;
            }

            // The chosen payment method is not allowed with this shipping:
            // the only one left is chosen, otherwise the customer picks.
            $updated = $this->service()->preselectSingleMethods($updated);
            $payment = $updated->payment_method_code === null ? null : (new PaymentService())->find($updated->payment_method_code, $updated->shipping_method_code);

            return $payment === null ? lang('Cart.paymentCleared') : lang('Cart.paymentReplaced', [$payment->name]);
        }, 'shipping');
    }

    /**
     * POST cart/payment (payment_method_code).
     */
    public function payment(): ResponseInterface|string
    {
        $cart = $this->cartOrNotFound();
        $data = $this->input(['payment_method_code' => ['label' => 'Cart.fields.payment_method_code', 'rules' => 'required|max_length[64]|alpha_dash']]);

        return $this->change($cart, lang('Cart.paymentSet'), $data, function (Cart $cart, array $data): void {
            $this->service()->setPaymentMethod($cart, (string) $data['payment_method_code']);
        }, 'payment');
    }

    /**
     * POST cart/coupon (coupon_code). Attempts are rate limited per IP and
     * session (CouponThrottle); a code is stored only when it applies.
     */
    public function coupon(): ResponseInterface|string
    {
        $cart = $this->cartOrNotFound();
        $data = $this->input(['coupon_code' => ['label' => 'Cart.fields.coupon_code', 'rules' => 'required|max_length[64]']]);

        if ($data !== null && ! CouponThrottle::allow($this->request->getIPAddress(), (string) session_id())) {
            $this->response->setHeader('Retry-After', (string) config(CartConfig::class)->couponAttemptSeconds);

            return $this->change($cart, '', [], static function (): never {
                throw CartException::withErrors(['coupon_code' => lang('Cart.coupon.tooManyAttempts')]);
            });
        }

        return $this->change($cart, lang('Cart.coupon.applied'), $data, function (Cart $cart, array $data): void {
            $this->service()->applyCoupon($cart, (string) $data['coupon_code']);
        });
    }

    /**
     * POST cart/coupon/remove.
     */
    public function removeCoupon(): ResponseInterface|string
    {
        $cart = $this->cartOrNotFound();

        return $this->change($cart, lang('Cart.coupon.removed'), [], function (Cart $cart): void {
            $this->service()->setCouponCode($cart, null);
        });
    }

    /**
     * Runs a change of the cart and answers with the cart partial (htmx) or
     * a redirect to the cart page.
     *
     * @param array<string, mixed>|null                   $data     validated input, null when validation failed
     * @param callable(Cart, array<string, mixed>): mixed $apply    may return a message replacing $message
     * @param string|null                                 $announce 'shipping' or 'payment': the htmx answer also carries a
     *                                                              screen reader announcement of that choice and the new total
     *
     * @throws PageNotFoundException when the item is not in the visitor's cart
     */
    private function change(Cart $cart, string $message, ?array $data, callable $apply, ?string $announce = null): ResponseInterface|string
    {
        $errors  = $data === null ? $this->validationErrors() : [];
        $default = $message;

        if ($data !== null) {
            try {
                $result = $apply($cart, $data);

                if (is_string($result)) {
                    $message = $result;
                }
            } catch (CartItemNotFoundException) {
                throw PageNotFoundException::forPageNotFound();
            } catch (CartException $e) {
                $errors = $e->getErrors();
            }
        }

        if ($this->wantsFragment()) {
            if ($errors === []) {
                $this->triggerCartUpdated();
            }

            // The announcement replaces the plain "saved" line; a message
            // the change itself chose (the payment method was cleared) stays
            $shown  = $announce !== null && $message === $default ? null : $message;
            $data   = $this->viewData($this->service()->current(), $errors === [] ? $shown : null, $errors);
            $status = view('IgniterShop\Cart\Views\Shop\_status', [
                'totals'   => $data['totals'],
                'announce' => $errors === [] ? $announce : null,
            ], ['saveData' => false]);

            // The live region is outside #cart (index.php): its text goes out
            // of band, and is emptied by every other answer
            return view(self::VIEW_CART, $data) . $status;
        }

        // Without htmx the page loads again: the fragment keeps the shipping or
        // payment choice in view instead of sending the visitor to the top.
        // An error or a message about the change goes first, so it stays at the top.
        $keepInView = $announce !== null && $errors === [] && $message === $default;
        $redirect   = redirect()->to(url_to('cart') . ($keepInView ? '#cart-' . $announce . '-choice' : ''))->withCookies();

        return $errors === [] ? $redirect->with('message', $message) : $redirect->with('errors', $errors);
    }

    private function allowItemChange(): bool
    {
        return CartThrottle::allow($this->request->getIPAddress(), (string) session_id());
    }

    /**
     * 429 Too Many Requests with the message: the given partial for htmx,
     * the cart page otherwise. `X-Swap-Error` lets htmx swap it in although
     * it is an error response (htmx-boost.js).
     */
    private function throttled(string $fragmentView): string
    {
        $this->response
            ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
            ->setHeader('Retry-After', (string) config(CartConfig::class)->itemChangeSeconds)
            ->setHeader('X-Swap-Error', 'true');

        $errors = ['cart' => lang('Cart.tooManyChanges')];

        if ($this->wantsFragment() && $fragmentView === self::VIEW_ADDED) {
            return view(self::VIEW_ADDED, ['message' => null, 'errors' => $errors]);
        }

        return view(
            $this->wantsFragment() ? self::VIEW_CART : self::VIEW_PAGE,
            $this->viewData($this->service()->current(), null, $errors),
        );
    }

    /**
     * @param array<string, array{label: string, rules: string}> $rules
     *
     * @return array<string, mixed>|null the validated fields, null when invalid
     */
    private function input(array $rules): ?array
    {
        $post = $this->request->getPost(array_keys($rules));

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return null;
        }

        return $this->validator?->getValidated() ?? [];
    }

    /**
     * @return array<string, string>
     */
    private function validationErrors(): array
    {
        return $this->validator?->getErrors() ?? [];
    }

    /**
     * @param array<string, string> $errors
     *
     * @return array<string, mixed>
     */
    private function viewData(?Cart $cart, ?string $message = null, array $errors = []): array
    {
        $cart     = $cart instanceof Cart ? $this->service()->preselectSingleMethods($cart) : null;
        $totals   = $cart instanceof Cart ? (new CartCalculator())->calculate($cart) : null;
        $hasLines = $totals !== null && $totals->lines !== [];
        $shipping = $hasLines ? (new ShippingService())->availableFor($totals->summary) : [];

        $flashErrors = session()->getFlashdata('errors');

        return [
            'cart'            => $cart,
            'lineCards'       => $hasLines ? $this->lineCards($totals->allLines()) : [],
            'totals'          => $totals,
            'shippingOptions' => $shipping,
            // Only payment methods allowed with the chosen shipping method.
            'paymentOptions' => $hasLines ? (new PaymentService())->available($totals->shipping?->code) : [],
            'freeShipping'   => $hasLines ? FreeShippingProgress::fromQuotes($shipping, $totals->subtotalGross) : null,
            'message'        => $message ?? session()->getFlashdata('message'),
            'errors'         => $errors !== [] ? $errors : (is_array($flashErrors) ? $flashErrors : []),
        ];
    }

    /**
     * The product summary (photo, link) of each line by product id, from
     * Cart::$productSummaryProvider; a product that is not visible has
     * none, and without a provider no line has one.
     *
     * @param list<CartLine> $lines
     *
     * @return array<int, ProductSummary>
     */
    private function lineCards(array $lines): array
    {
        $class    = config(CartConfig::class)->productSummaryProvider;
        $provider = $class === null ? null : new $class();

        if (! $provider instanceof ProductSummaryProviderInterface) {
            return [];
        }

        $ids   = array_values(array_unique(array_map(static fn (CartLine $line): int => $line->productId, $lines)));
        $cards = [];

        foreach ($provider->summaries($ids, $this->request->getLocale()) as $card) {
            $cards[$card->id] = $card;
        }

        return $cards;
    }

    private function cartOrNotFound(): Cart
    {
        $cart = $this->service()->current();

        if (! $cart instanceof Cart) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $cart;
    }

    /**
     * Lets other parts of the page (a mini cart) refresh themselves.
     */
    private function triggerCartUpdated(): void
    {
        if ($this->response instanceof HtmxResponse) {
            $this->response->triggerClientEvent('cart-updated');
        }
    }

    private function service(): CartService
    {
        return $this->carts ??= new CartService();
    }
}
