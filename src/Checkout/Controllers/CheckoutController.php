<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Controllers;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Cart\Config\CartReminders;
use IgniterShop\Cart\Data\CartTotals;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Libraries\CartCookie;
use IgniterShop\Cart\Libraries\CouponThrottle;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Checkout\Libraries\CheckoutCountries;
use IgniterShop\Checkout\Libraries\CheckoutForm;
use IgniterShop\Checkout\Libraries\PickupPointStep;
use IgniterShop\Checkout\Libraries\Terms;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Exceptions\CartAlreadyOrderedException;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\PaymentRedirect;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Services\ShippingService;

/**
 * The single-page checkout: GET shows the form for the visitor's cart,
 * POST places the order and redirects to its signed order page.
 *
 * A cart that already became an order (a double submit, the back button)
 * redirects to that order instead of placing another one.
 */
class CheckoutController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    private ?CartService $carts           = null;
    private ?CheckoutCountries $countries = null;

    public function index(): RedirectResponse|string
    {
        $ordered = $this->orderedCartOrder();

        if ($ordered instanceof Order) {
            return $this->toOrder($ordered);
        }

        $cart   = $this->cart()->current();
        $totals = $cart instanceof Cart ? (new CartCalculator())->calculate($cart) : null;

        if (! $cart instanceof Cart || ! $totals instanceof CartTotals || $totals->lines === []) {
            return redirect()->to(url_to('cart'))->with('error', lang('Checkout.errors.emptyCart'));
        }

        if ($totals->hasUnavailableLines()) {
            return redirect()->to(url_to('cart'))->with('error', lang('Checkout.errors.unavailableLines'));
        }

        // The only shipping or payment method is chosen for the customer.
        $cart   = $this->cart()->preselectSingleMethods($cart);
        $totals = (new CartCalculator())->calculate($cart);

        // The page has alerts of its own, so the layout skips its flash block.
        $flashErrors  = session()->getFlashdata('errors');
        $flashMessage = session()->getFlashdata('message');
        $flashError   = session()->getFlashdata('error');
        $terms        = new Terms();
        $form         = $this->formValues($cart);
        $countries    = $this->countryOptions($form);

        return view('IgniterShop\Checkout\Views\Shop\index', [
            'totals'         => $totals,
            'form'           => $form,
            'errors'         => is_array($flashErrors) ? $flashErrors : [],
            'message'        => is_string($flashMessage) && $flashMessage !== '' ? $flashMessage : null,
            'error'          => is_string($flashError) && $flashError !== '' ? $flashError : null,
            'termsUrl'       => $terms->url($this->request->getLocale()),
            'termsAvailable' => $terms->version() !== null,
            'infoLinks'      => $terms->infoLinks($this->request->getLocale()),
            'saveContact'    => CartReminders::current()->enabled,
            'loginUrl'       => auth()->loggedIn() ? null : url_to('login'),
            'countries'      => $countries,
            'zipPatterns'    => CheckoutForm::zipPatterns(),
            'businessIds'    => CheckoutForm::businessIds(array_keys($countries)),
            ...$this->methodOptions($totals, $form['shipping_method_code']),
        ]);
    }

    /**
     * POST checkout/contact (email, marketing_consent), sent by htmx when
     * either changes while cart reminders are on (docs/cart-reminders.md).
     * Keeps the address, the consent and the language on the cart. With
     * CartReminders::$requireMarketingConsent the address is only kept
     * while the consent box is ticked. htmx gets the fresh CSRF token back
     * out of band; without htmx it redirects to the checkout.
     */
    public function contact(): RedirectResponse|string
    {
        $cart      = $this->cart()->current();
        $reminders = CartReminders::current();

        if ($reminders->enabled && $cart instanceof Cart && ! $cart->isOrdered()) {
            $email   = $this->request->getPost('email');
            $email   = is_string($email) ? trim($email) : '';
            $consent = $this->request->getPost('marketing_consent') === '1';

            if (! $this->validateData(['email' => $email], ['email' => 'permit_empty|max_length[254]|valid_email'])) {
                $email = '';
            }

            $keep = $consent || ! $reminders->requireMarketingConsent;

            try {
                $this->cart()->setReminderContact($cart, $keep ? $email : null, $consent, $this->request->getLocale());
            } catch (CartException) {
                // Nothing to remember; the order form still has the values.
            }
        }

        if (! $this->wantsFragment()) {
            return redirect()->route('checkout');
        }

        return view('IgniterShop\Checkout\Views\Shop\_csrf_refresh');
    }

    /**
     * POST checkout/methods (shipping_method_code, payment_method_code),
     * sent by htmx when either choice changes. Saves the choice on the cart
     * and returns the methods block, where a payment method that cannot be
     * combined with the new shipping is dropped with a message, and the
     * order summary out of band. Without htmx it redirects to the checkout.
     */
    public function methods(): RedirectResponse|string
    {
        $cart = $this->cart()->current();

        if (! $cart instanceof Cart || $cart->isOrdered()) {
            if (! $this->wantsFragment()) {
                return redirect()->route('checkout');
            }

            // htmx follows a 302 itself; HX-Redirect makes it load the page.
            $this->response->setHeader('HX-Redirect', url_to('checkout'));

            return '';
        }

        $shipping = $this->postCode('shipping_method_code');
        $payment  = $this->postCode('payment_method_code');
        $message  = null;
        $announce = null;
        $errors   = [];

        try {
            if ($shipping !== '' && $shipping !== (string) $cart->shipping_method_code) {
                $cart     = $this->cart()->setShippingMethod($cart, $shipping);
                $announce = 'shipping';
            }

            if ($payment !== '' && ! (new PaymentService())->find($payment, $cart->shipping_method_code) instanceof PaymentOption) {
                $message = lang('Checkout.paymentCleared');
                $payment = '';
            } elseif ($payment !== '' && $payment !== (string) $cart->payment_method_code) {
                $cart     = $this->cart()->setPaymentMethod($cart, $payment);
                $announce = 'payment';
            }
        } catch (CartException $e) {
            $errors   = $e->getErrors();
            $announce = null;
        }

        if (! $this->wantsFragment()) {
            return redirect()->route('checkout');
        }

        if ($errors === []) {
            $cart = $this->cart()->preselectSingleMethods($cart);

            // The payment method was dropped, and the only one left is chosen instead.
            $replacement = $message === null || $cart->payment_method_code === null
                ? null
                : (new PaymentService())->find($cart->payment_method_code, $cart->shipping_method_code);

            if ($replacement instanceof PaymentOption) {
                $message = lang('Checkout.paymentReplaced', [$replacement->name]);
            }
        }

        $totals = (new CartCalculator())->calculate($cart);
        $form   = [
            'shipping_method_code' => (string) $cart->shipping_method_code,
            'payment_method_code'  => $payment !== '' ? $payment : (string) $cart->payment_method_code,
        ];

        return view('IgniterShop\Checkout\Views\Shop\_methods', [
            'form'           => $form,
            'errors'         => $errors,
            'methodsMessage' => $message,
            ...$this->methodOptions($totals, $form['shipping_method_code']),
        ]) . $this->summaryOob($totals)
            . view('IgniterShop\Cart\Views\Shop\_status', ['totals' => $totals, 'announce' => $announce], ['saveData' => false])
            . view('IgniterShop\Checkout\Views\Shop\_csrf_refresh');
    }

    /**
     * POST checkout/pickup-point: the point picked in the carrier's picker
     * (fields `pickup[…]`), validated by the carrier of the cart's method.
     * htmx gets the pickup point block back, plus the fresh CSRF token for
     * the checkout form out of band; without htmx it redirects to the
     * checkout.
     */
    public function pickupPoint(): RedirectResponse|string
    {
        $cart = $this->cart()->current();

        if (! $cart instanceof Cart || $cart->isOrdered()) {
            if (! $this->wantsFragment()) {
                return redirect()->route('checkout');
            }

            $this->response->setHeader('HX-Redirect', url_to('checkout'));

            return '';
        }

        $input  = $this->request->getPost('pickup');
        $step   = new PickupPointStep(carts: $this->cart());
        $errors = [];

        try {
            $cart = $step->choose($cart, is_array($input) ? $input : [], $this->request->getLocale());
        } catch (CartException $e) {
            $errors = $e->getErrors();
        }

        if (! $this->wantsFragment()) {
            $redirect = redirect()->route('checkout');

            return $errors === [] ? $redirect : $redirect->with('errors', $errors);
        }

        return $step->render($cart, $this->request->getLocale(), $errors)
            . view('IgniterShop\Checkout\Views\Shop\_csrf_refresh');
    }

    /**
     * POST checkout/coupon (coupon_code). Attempts are rate limited per IP
     * and session (CouponThrottle); a code is stored only when it applies.
     * htmx gets the coupon block and the order summary out of band;
     * without htmx it redirects to the checkout.
     */
    public function coupon(): RedirectResponse|string
    {
        return $this->changeCoupon(function (Cart $cart): string {
            $code = $this->request->getPost('coupon_code');

            if (! CouponThrottle::allow($this->request->getIPAddress(), (string) session_id())) {
                throw CartException::withErrors(['coupon_code' => lang('Cart.coupon.tooManyAttempts')]);
            }

            $this->cart()->applyCoupon($cart, is_string($code) ? $code : '');

            return lang('Cart.coupon.applied');
        });
    }

    /**
     * POST checkout/coupon/remove.
     */
    public function removeCoupon(): RedirectResponse|string
    {
        return $this->changeCoupon(function (Cart $cart): string {
            $this->cart()->setCouponCode($cart, null);

            return lang('Cart.coupon.removed');
        });
    }

    /**
     * POST checkout. Rate limited per IP (checkout-throttle).
     */
    public function place(): ResponseInterface
    {
        $ordered = $this->orderedCartOrder();

        if ($ordered instanceof Order) {
            return $this->toOrder($ordered);
        }

        $cart = $this->cart()->current();

        if (! $cart instanceof Cart) {
            return redirect()->to(url_to('cart'))->with('error', lang('Checkout.errors.emptyCart'));
        }

        $post  = $this->request->getPost(CheckoutForm::FIELDS);
        $input = CheckoutForm::normalise(is_array($post) ? $post : []);

        if (! $this->validateData($input, CheckoutForm::rules($input))) {
            return $this->backWithErrors($this->validator?->getErrors() ?? []);
        }

        // Placement refuses the combination as well; this names the reason.
        $payment = (new PaymentService())->find($input['payment_method_code']);

        if ($payment instanceof PaymentOption && ! $payment->allowsShipping($input['shipping_method_code'])) {
            return $this->backWithErrors(['payment_method_code' => lang('Checkout.errors.paymentNotAllowed')]);
        }

        // The version the customer is accepting right now; without a
        // published terms page there is nothing to accept.
        $termsVersion = (new Terms())->version();

        if ($termsVersion === null) {
            return $this->backWithErrors(['terms' => lang('Checkout.errors.termsUnavailable')]);
        }

        $userId = auth()->id();
        $data   = CheckoutForm::toData(
            $input,
            $termsVersion,
            $userId !== null ? (int) $userId : null,
            $this->request->getIPAddress(),
            $this->request->getLocale(),
        );

        try {
            $order = (new OrderPlacementService())->place($cart, $data);
        } catch (CartAlreadyOrderedException $e) {
            $order = model(OrderModel::class, false)->find($e->orderId);

            return $order instanceof Order ? $this->toOrder($order) : redirect()->to(url_to('cart'));
        } catch (OrderException $e) {
            return $this->backWithErrors($e->getErrors());
        }

        // An online payment goes straight to the gateway; if it cannot be
        // started, the order page offers it again.
        if ($this->request instanceof IncomingRequest && (new OnlinePayments())->isOnline($order)) {
            session()->setFlashdata('orderPlaced', $order->public_id);

            return (new PaymentRedirect())->toGateway($order, $this->request, $this->response);
        }

        return $this->toOrder($order)->with('orderPlaced', $order->public_id);
    }

    /**
     * Shipping methods available for the cart, and the payment methods
     * allowed with the chosen one (all of them while none is chosen).
     *
     * @return array{shippingOptions: list<ShippingQuote>, paymentOptions: list<PaymentOption>}
     */
    private function methodOptions(CartTotals $totals, string $shippingCode): array
    {
        $shipping = (new ShippingService())->availableFor($totals->summary);
        $codes    = array_map(static fn (ShippingQuote $quote): string => $quote->code, $shipping);

        return [
            'shippingOptions' => $shipping,
            'paymentOptions'  => (new PaymentService())->available(in_array($shippingCode, $codes, true) ? $shippingCode : null),
        ];
    }

    /**
     * Runs a coupon change on the visitor's open cart and answers with the
     * coupon block and the summary (htmx) or a redirect to the checkout.
     *
     * @param callable(Cart): string $apply returns the message; throws CartException with the error
     */
    private function changeCoupon(callable $apply): RedirectResponse|string
    {
        $cart = $this->cart()->current();

        if (! $cart instanceof Cart || $cart->isOrdered()) {
            if (! $this->wantsFragment()) {
                return redirect()->route('checkout');
            }

            $this->response->setHeader('HX-Redirect', url_to('checkout'));

            return '';
        }

        $message = null;
        $errors  = [];

        try {
            $message = $apply($cart);
        } catch (CartException $e) {
            $errors = $e->getErrors();
        }

        if (! $this->wantsFragment()) {
            $redirect = redirect()->route('checkout');

            return $errors === [] ? $redirect->with('message', $message) : $redirect->with('errors', $errors);
        }

        $cart   = $this->cart()->current() ?? $cart;
        $totals = (new CartCalculator())->calculate($cart);

        return view('IgniterShop\Checkout\Views\Shop\_coupon', [
            'totals'        => $totals,
            'couponMessage' => $message,
            'couponError'   => $errors['coupon_code'] ?? ($errors === [] ? null : implode(' ', $errors)),
        ]) . $this->summaryOob($totals)
            . view('IgniterShop\Checkout\Views\Shop\_csrf_refresh');
    }

    /**
     * The totals of the order summary and of the bar at the top of the
     * page, swapped out of band. Every variable is passed each time: the
     * view service keeps the data of one render for the next.
     */
    private function summaryOob(CartTotals $totals): string
    {
        return view('IgniterShop\Checkout\Views\Shop\_summary', ['totals' => $totals, 'id' => 'checkout-totals', 'oob' => true], ['saveData' => false])
            . view('IgniterShop\Checkout\Views\Shop\_summary', ['totals' => $totals, 'oob' => true, 'id' => 'checkout-bar-totals'], ['saveData' => false])
            . view('IgniterShop\Checkout\Views\Shop\_bar_total', ['totals' => $totals, 'oob' => true], ['saveData' => false]);
    }

    /**
     * A posted method code, or '' when it is missing or malformed.
     */
    private function postCode(string $field): string
    {
        $value = $this->request->getPost($field);

        return is_string($value) && preg_match('/\A[a-z0-9_-]{1,64}\z/i', $value) === 1 ? $value : '';
    }

    /**
     * The order of the cart in the visitor's cookie, when that cart was
     * already ordered. A cart of another user is never followed.
     */
    private function orderedCartOrder(): ?Order
    {
        $publicId = (new CartCookie())->read();

        if ($publicId === null) {
            return null;
        }

        $cart   = model(CartModel::class, false)->where('public_id', $publicId)->first();
        $userId = auth()->id();

        if (
            ! $cart instanceof Cart
            || $cart->order_id === null
            || ($cart->user_id !== null && $cart->user_id !== ($userId !== null ? (int) $userId : null))
        ) {
            return null;
        }

        $order = model(OrderModel::class, false)->find($cart->order_id);

        return $order instanceof Order ? $order : null;
    }

    private function toOrder(Order $order): RedirectResponse
    {
        return redirect()->to((new OrderLinks())->signedUrl($order));
    }

    /**
     * @param array<string, string> $errors
     */
    private function backWithErrors(array $errors): RedirectResponse
    {
        return redirect()->route('checkout')->withInput()->with('errors', $errors);
    }

    /**
     * Values to show in the form: what was just submitted, else what the
     * signed-in customer has on file, else what the cart remembers.
     *
     * @return array<string, string>
     */
    private function formValues(Cart $cart): array
    {
        $values = array_fill_keys(CheckoutForm::FIELDS, '');

        $values['billing_country_code']  = $this->countries()->default();
        $values['shipping_country_code'] = $values['billing_country_code'];
        $values['ship_to_billing']       = '1';
        $values['shipping_method_code']  = (string) $cart->shipping_method_code;
        $values['payment_method_code']   = (string) $cart->payment_method_code;
        $values['email']                 = (string) $cart->email;
        $values['marketing_consent']     = $cart->hasMarketingConsent() ? '1' : '';

        $values = array_merge($values, $this->addressValues('billing', $cart->billing_address), $this->addressValues('shipping', $cart->shipping_address));
        $values = array_merge($values, $this->customerValues());

        $old = session()->getFlashdata('_ci_old_input');

        if (is_array($old) && is_array($old['post'] ?? null)) {
            foreach (CheckoutForm::FIELDS as $field) {
                $value = $old['post'][$field] ?? null;

                $values[$field] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $values;
    }

    /**
     * @param array<string, string>|null $address
     *
     * @return array<string, string>
     */
    private function addressValues(string $prefix, ?array $address): array
    {
        if ($address === null) {
            return [];
        }

        $values = [];

        foreach (['street', 'city', 'zip', 'country_code'] as $field) {
            if (($address[$field] ?? '') !== '') {
                $values[$prefix . '_' . $field] = (string) $address[$field];
            }
        }

        if ($prefix === 'shipping') {
            foreach (['name', 'company', 'phone'] as $field) {
                $values['shipping_' . $field] = (string) ($address[$field] ?? '');
            }
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function customerValues(): array
    {
        $userId = auth()->id();

        if ($userId === null) {
            return [];
        }

        $customer = model(CustomerModel::class, false)->findByUserId((int) $userId);
        $values   = ['email' => (string) (auth()->user()->email ?? '')];

        if (! $customer instanceof Customer) {
            return array_filter($values, static fn (string $value): bool => $value !== '');
        }

        $values = [
            'email'        => $customer->email,
            'phone'        => (string) $customer->phone,
            'first_name'   => (string) $customer->first_name,
            'last_name'    => (string) $customer->last_name,
            'company_name' => (string) $customer->company_name,
            'company_id'   => (string) $customer->company_id,
            'tax_id'       => (string) $customer->tax_id,
            'vat_id'       => (string) $customer->vat_id,
            'is_company'   => $customer->company_id !== null ? '1' : '',
        ];

        $addresses = model(CustomerAddressModel::class, false);

        foreach (CustomerAddress::TYPES as $type) {
            $address = $addresses->findDefault((int) $customer->id, $type);

            if ($address instanceof CustomerAddress) {
                $values = array_merge($values, $this->addressValues($type, [
                    'name'         => $address->name,
                    'company'      => (string) $address->company,
                    'street'       => $address->street,
                    'city'         => $address->city,
                    'zip'          => $address->zip,
                    'country_code' => $address->country_code,
                    'phone'        => (string) $address->phone,
                ]));
            }
        }

        return array_filter($values, static fn (string $value): bool => $value !== '');
    }

    private function cart(): CartService
    {
        return $this->carts ??= new CartService();
    }

    private function countries(): CheckoutCountries
    {
        return $this->countries ??= new CheckoutCountries();
    }

    /**
     * Countries of the address selects: code => name in the visitor's
     * language, the offered ones (CheckoutCountries) plus any already on the form.
     *
     * @param array<string, string> $form
     *
     * @return array<string, string>
     */
    private function countryOptions(array $form): array
    {
        return $this->countries()->options(
            $this->request->getLocale(),
            [$form['billing_country_code'] ?? '', $form['shipping_country_code'] ?? ''],
        );
    }
}
