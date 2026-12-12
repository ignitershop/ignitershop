<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Services;

use Closure;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Entities\CartItem;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Exceptions\CartItemNotFoundException;
use IgniterShop\Cart\Libraries\CartCookie;
use IgniterShop\Cart\Libraries\StockPolicy;
use IgniterShop\Cart\Models\CartItemModel;
use IgniterShop\Cart\Models\CartModel;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Libraries\StaffAccount;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Services\ShippingService;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * The visitor's cart and every change to it.
 *
 * The current cart is found through a cookie holding its ULID, or, for a
 * signed-in user, their latest open cart. It is created lazily on the first
 * add. Item ids coming from the browser are always looked up inside the
 * given cart, so nobody can touch another cart's items.
 *
 * Refused changes throw CartException with translated messages per field.
 *
 * @internal
 */
final readonly class CartService
{
    /**
     * Address fields kept on a cart (as JSON), with their validation rules.
     */
    public const array ADDRESS_RULES = [
        'name'         => 'required|max_length[191]',
        'company'      => 'permit_empty|max_length[191]',
        'street'       => 'required|max_length[191]',
        'city'         => 'required|max_length[191]',
        'zip'          => 'required|max_length[16]|regex_match[/^[0-9A-Za-z -]+$/]',
        'country_code' => 'required|exact_length[2]|alpha',
        'phone'        => 'permit_empty|max_length[32]|regex_match[/^\+?[0-9 ()\/-]+$/]',
    ];

    /**
     * Pickup point fields kept on a cart (as JSON, PickupPoint::toArray()),
     * with their validation rules. `carrier` is the carrier's code, `id`
     * its point id; `meta` (carrier specific strings) is checked by
     * PICKUP_POINT_META_RULE.
     */
    public const array PICKUP_POINT_RULES = [
        'carrier'      => 'required|alpha_dash|max_length[32]',
        'id'           => 'required|alpha_dash|max_length[64]',
        'type'         => 'required|alpha_dash|max_length[16]',
        'name'         => 'required|max_length[191]',
        'street'       => 'permit_empty|max_length[191]',
        'city'         => 'required|max_length[191]',
        'zip'          => 'required|max_length[16]|regex_match[/^[0-9A-Za-z -]+$/]',
        'country_code' => 'required|exact_length[2]|alpha',
    ];

    /**
     * Keys and values of a pickup point's `meta`: at most 8 entries, keys
     * like `carrier_id`, values up to 64 safe characters.
     */
    public const string PICKUP_POINT_META_KEY = '/\A[a-z][a-z0-9_]{0,31}\z/';

    public const string PICKUP_POINT_META_VALUE = '/\A[A-Za-z0-9 ._\/-]{0,64}\z/';

    private CartModel $carts;
    private CartItemModel $items;
    private ProductVariantModel $variants;
    private ProductModel $products;
    private ShippingService $shipping;
    private PaymentService $payments;
    private CartCalculator $calculator;
    private CartCookie $cookie;
    private CartConfig $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(
        ?CartModel $carts = null,
        ?CartItemModel $items = null,
        ?ProductVariantModel $variants = null,
        ?ProductModel $products = null,
        ?ShippingService $shipping = null,
        ?PaymentService $payments = null,
        ?CartCalculator $calculator = null,
        ?CartCookie $cookie = null,
    ) {
        $this->carts      = $carts ?? model(CartModel::class, false);
        $this->items      = $items ?? model(CartItemModel::class, false);
        $this->variants   = $variants ?? model(ProductVariantModel::class, false);
        $this->products   = $products ?? model(ProductModel::class, false);
        $this->shipping   = $shipping ?? new ShippingService();
        $this->payments   = $payments ?? new PaymentService();
        $this->calculator = $calculator ?? new CartCalculator($this->shipping, $this->payments);
        $this->cookie     = $cookie ?? new CartCookie();
        $this->config     = config(CartConfig::class);
        $this->db         = db_connect();
    }

    /**
     * The visitor's open cart, or null when they have none yet. Never creates one.
     *
     * A cart that belongs to a user is only returned to that user while
     * signed in, so a cookie left behind on a shared computer shows nothing.
     */
    public function current(): ?Cart
    {
        $userId   = $this->currentUserId();
        $publicId = $this->cookie->read();

        if ($publicId !== null) {
            $cart = $this->carts->findOpenByPublicId($publicId);

            if ($cart instanceof Cart && ($cart->user_id === null || $cart->user_id === $userId)) {
                return $cart;
            }
        }

        if ($userId !== null) {
            $cart = $this->carts->findOpenForUser($userId);

            if ($cart instanceof Cart) {
                if ($publicId !== $cart->public_id) {
                    $this->cookie->write($cart->public_id);
                }

                return $cart;
            }
        }

        return null;
    }

    /**
     * The visitor's open cart, created (and its cookie set) when there is none.
     */
    public function currentOrCreate(): Cart
    {
        $cart = $this->current();

        if ($cart instanceof Cart) {
            return $cart;
        }

        $cart = $this->create($this->currentUserId());
        $this->cookie->write($cart->public_id);

        return $cart;
    }

    /**
     * A new, empty cart with a fresh ULID.
     */
    public function create(?int $userId = null): Cart
    {
        $id = $this->carts->insert([
            'public_id' => (new Uuid())->ulid()->toBase32(),
            'user_id'   => $userId,
        ]);

        if ($id === false) {
            throw CartException::withErrors($this->carts->errors());
        }

        return $this->reload((int) $id);
    }

    /**
     * An open cart by its public id.
     */
    public function findOpen(string $publicId): ?Cart
    {
        return $this->carts->findOpenByPublicId($publicId);
    }

    /**
     * @return list<CartItem>
     */
    public function items(Cart $cart): array
    {
        return $this->items->forCart((int) $cart->id);
    }

    /**
     * Adds pieces of a variant. A variant already in the cart gets the
     * pieces added to its line.
     *
     * @throws CartException when the variant cannot be bought, or the
     *                       quantity is out of range or above the stock
     */
    public function addItem(Cart $cart, int $variantId, int $quantity = 1): CartItem
    {
        $this->assertOpen($cart);
        $this->assertQuantity($quantity);

        $variant = $this->purchasableVariant($variantId);

        // Made with the customer's own text: ordered only through a
        // customer request and the seller's quote (addInquiryItem)
        if ($variant->requiresPersonalization()) {
            throw CartException::forPersonalization();
        }

        $existing = $this->items->findByVariant((int) $cart->id, $variantId);
        $total    = ($existing instanceof CartItem ? $existing->quantity : 0) + $quantity;

        $this->assertQuantity($total);
        $this->assertStock($variant, $total);

        if ($existing instanceof CartItem) {
            $this->saveItem($existing->id, ['quantity' => $total]);
            $itemId = $existing->id;
        } else {
            $itemId = $this->insertItem([
                'cart_id'    => $cart->id,
                'variant_id' => $variantId,
                'quantity'   => $total,
            ]);
        }

        $this->touch($cart);

        return $this->reloadItem($cart, $itemId);
    }

    /**
     * Puts an accepted made-to-measure quote into the cart as one line with
     * the quoted quantity. The line stores no price: it is read from the
     * quote every time (Cart::$inquiryLineProvider), and its quantity cannot
     * be changed. A quote is in at most one open cart: a line left in
     * another open cart (another browser) moves here.
     *
     * The caller (the Inquiries domain) checks that the quote may be ordered.
     *
     * @throws CartException
     */
    public function addInquiryItem(Cart $cart, int $inquiryId, int $quantity): CartItem
    {
        $this->assertOpen($cart);
        $this->assertQuantity($quantity);

        $itemId = 0;

        $this->transaction(function () use ($cart, $inquiryId, $quantity, &$itemId): void {
            $elsewhere = $this->db->table('cart_items ci')
                ->select('ci.id')
                ->join('carts c', 'c.id = ci.cart_id')
                ->where('ci.inquiry_id', $inquiryId)
                ->where('ci.cart_id !=', $cart->id)
                ->where('c.order_id')
                ->get()
                ->getResultArray();

            if ($elsewhere !== []) {
                $this->items->delete(array_map(static fn (array $row): int => (int) $row['id'], $elsewhere));
            }

            $existing = $this->items->findByInquiry((int) $cart->id, $inquiryId);

            if ($existing instanceof CartItem) {
                $this->saveItem($existing->id, ['quantity' => $quantity]);
                $itemId = $existing->id;

                return;
            }

            $itemId = $this->insertItem([
                'cart_id'    => $cart->id,
                'variant_id' => null,
                'inquiry_id' => $inquiryId,
                'quantity'   => $quantity,
            ]);
        });

        $this->touch($cart);

        return $this->reloadItem($cart, $itemId);
    }

    /**
     * Sets the quantity of an item of this cart. A quote line keeps the
     * quoted quantity.
     *
     * @throws CartException
     * @throws CartItemNotFoundException when the item is not in this cart
     */
    public function updateItem(Cart $cart, int $itemId, int $quantity): CartItem
    {
        $this->assertOpen($cart);

        $item = $this->itemOf($cart, $itemId);

        if ($item->isInquiry() || $item->variant_id === null) {
            throw CartException::forFixedQuantity();
        }

        $this->assertQuantity($quantity);
        $this->assertStock($this->purchasableVariant($item->variant_id), $quantity);

        $this->saveItem($item->id, ['quantity' => $quantity]);
        $this->touch($cart);

        return $this->reloadItem($cart, $item->id);
    }

    /**
     * Removes an item of this cart. Removing works for unavailable lines too.
     *
     * @throws CartItemNotFoundException when the item is not in this cart
     */
    public function removeItem(Cart $cart, int $itemId): void
    {
        $this->assertOpen($cart);

        $item = $this->itemOf($cart, $itemId);

        $this->items->where('cart_id', $cart->id)->delete($item->id);
        $this->touch($cart);
    }

    /**
     * Removes every item of this cart; the cart itself, its coupon and its
     * chosen shipping and payment stay.
     */
    public function clear(Cart $cart): void
    {
        $this->assertOpen($cart);

        $this->items->where('cart_id', $cart->id)->delete();
        $this->touch($cart);
    }

    /**
     * @throws CartException
     */
    public function setEmail(Cart $cart, ?string $email): Cart
    {
        $email = $email !== null ? mb_strtolower(trim($email)) : null;

        return $this->updateCart($cart, ['email' => $email === '' ? null : $email]);
    }

    /**
     * What a cart reminder needs, as typed at checkout: the e-mail, whether
     * the marketing consent box is ticked and the language. The consent
     * keeps its first timestamp while it stays ticked; unticking clears it.
     *
     * @throws CartException
     */
    public function setReminderContact(Cart $cart, ?string $email, bool $consent, string $locale): Cart
    {
        $email     = $email !== null ? mb_strtolower(trim($email)) : null;
        $consentAt = $cart->marketing_consent_at;

        return $this->updateCart($cart, [
            'email'                => $email === '' ? null : $email,
            'locale'               => $locale,
            'marketing_consent_at' => $consent ? ($consentAt instanceof Time ? $consentAt : Time::now())->toDateTimeString() : null,
        ]);
    }

    /**
     * Chooses a shipping method; null clears it. The method must be
     * available for this cart (active, ships to its country, …).
     *
     * A chosen payment method that cannot be combined with the new shipping
     * method is cleared in the same write; compare payment_method_code of
     * the returned cart to tell the customer.
     *
     * @throws CartException
     */
    public function setShippingMethod(Cart $cart, ?string $code): Cart
    {
        $data = ['shipping_method_code' => $code];

        if ($code !== null) {
            $summary = $this->calculator->calculate($cart)->summary;

            if (! $this->shipping->quote($code, $summary) instanceof ShippingQuote) {
                throw CartException::forUnknownShippingMethod();
            }

            $payment = $cart->payment_method_code;

            if ($payment !== null && ! $this->payments->find($payment, $code) instanceof PaymentOption) {
                $data['payment_method_code'] = null;
            }
        }

        // A pickup point belongs to the method it was chosen for.
        if ($code !== $cart->shipping_method_code) {
            $data['pickup_point'] = null;
        }

        return $this->updateCart($cart, $data);
    }

    /**
     * Chooses the only shipping method, and then the only payment method,
     * when exactly one is available and the cart has none chosen yet. A
     * shipping method counts as chosen only when it is still available (the
     * checked quote of the totals); a stale stored code counts as none. A choice
     * already made, an empty cart or an ordered cart is left alone. Meant
     * for the pages that show the choice (cart, checkout).
     */
    public function preselectSingleMethods(Cart $cart): Cart
    {
        if ($cart->isOrdered() || ((string) $cart->shipping_method_code !== '' && (string) $cart->payment_method_code !== '')) {
            return $cart;
        }

        $totals = $this->calculator->calculate($cart);

        if ($totals->lines === []) {
            return $cart;
        }

        try {
            $shippingCode = $totals->shipping?->code;

            if ($shippingCode === null) {
                $quotes = $this->shipping->availableFor($totals->summary);

                if (count($quotes) === 1) {
                    $cart         = $this->setShippingMethod($cart, $quotes[0]->code);
                    $shippingCode = $quotes[0]->code;
                }
            }

            if ((string) $cart->payment_method_code === '') {
                $options = $this->payments->available($shippingCode);

                if (count($options) === 1) {
                    $cart = $this->setPaymentMethod($cart, $options[0]->code);
                }
            }
        } catch (CartException) {
            // Nothing is preselected; the customer chooses.
        }

        return $cart;
    }

    /**
     * Stores the pickup point chosen for the cart's shipping method; null
     * clears it. The method must need a point of the same carrier. The
     * caller checks the point with the carrier first
     * (PickupPointProviderInterface::validatePoint()); this only checks the
     * shape and keeps the clean fields, plus the method code the point was
     * chosen for.
     *
     * @throws CartException
     */
    public function setPickupPoint(Cart $cart, ?PickupPoint $point): Cart
    {
        if (! $point instanceof PickupPoint) {
            return $this->updateCart($cart, ['pickup_point' => null]);
        }

        $code  = $cart->shipping_method_code;
        $quote = $code !== null ? $this->shipping->quote($code, $this->calculator->calculate($cart)->summary) : null;

        if (! $quote instanceof ShippingQuote || ! $quote->requiresPickupPoint() || $quote->carrier !== $point->carrier) {
            throw CartException::forPickupPoint();
        }

        $data  = $point->toArray();
        $clean = [];

        foreach (array_keys(self::PICKUP_POINT_RULES) as $field) {
            $clean[$field] = trim($data[$field]);
        }

        $clean['country_code'] = strtoupper($clean['country_code']);

        if (count($data['meta']) > 8) {
            throw CartException::forPickupPoint();
        }

        foreach ($data['meta'] as $key => $value) {
            if (preg_match(self::PICKUP_POINT_META_KEY, $key) !== 1 || preg_match(self::PICKUP_POINT_META_VALUE, $value) !== 1) {
                throw CartException::forPickupPoint();
            }
        }

        $rules = [];

        foreach (self::PICKUP_POINT_RULES as $field => $rule) {
            $rules[$field] = ['label' => 'Cart.pickupPoint.' . $field, 'rules' => $rule];
        }

        $validation = service('validation', null, false);

        if (! $validation->setRules($rules)->run($clean)) {
            throw CartException::withErrors($validation->getErrors());
        }

        $clean['meta']                 = (object) $data['meta'];
        $clean['shipping_method_code'] = $code;

        return $this->updateCart($cart, ['pickup_point' => json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * Chooses a payment method; null clears it. With a shipping method
     * chosen, the payment method must be allowed with it.
     *
     * @throws CartException
     */
    public function setPaymentMethod(Cart $cart, ?string $code): Cart
    {
        if ($code !== null && ! $this->payments->find($code, $cart->shipping_method_code) instanceof PaymentOption) {
            throw CartException::forUnknownPaymentMethod();
        }

        return $this->updateCart($cart, ['payment_method_code' => $code]);
    }

    /**
     * @param array<string, mixed>|null $address name, company, street, city, zip, country_code, phone
     *
     * @throws CartException
     */
    public function setShippingAddress(Cart $cart, ?array $address): Cart
    {
        return $this->updateCart($cart, ['shipping_address' => $this->encodeAddress($address)]);
    }

    /**
     * @param array<string, mixed>|null $address name, company, street, city, zip, country_code, phone
     *
     * @throws CartException
     */
    public function setBillingAddress(Cart $cart, ?array $address): Cart
    {
        return $this->updateCart($cart, ['billing_address' => $this->encodeAddress($address)]);
    }

    /**
     * Applies a coupon code typed by the customer: it is stored only when
     * the discount step of CartCalculator accepts it for this cart;
     * otherwise the cart keeps its previous code and the reason is thrown.
     *
     * @throws CartException with `coupon_code` when the code is malformed or gives nothing
     */
    public function applyCoupon(Cart $cart, string $code, ?CartCalculator $calculator = null): Cart
    {
        $code = strtoupper(trim($code));

        if ($code === '' || strlen($code) > 64 || preg_match('/\A[A-Z0-9_-]+\z/', $code) !== 1) {
            throw CartException::withErrors(['coupon_code' => lang('Cart.coupon.invalid')]);
        }

        $previous = $cart->coupon_code;
        $updated  = $this->setCouponCode($cart, $code);
        $error    = ($calculator ?? new CartCalculator())->calculate($updated)->couponError();

        if ($error !== null) {
            $this->setCouponCode($updated, $previous);

            throw CartException::withErrors(['coupon_code' => $error]);
        }

        return $updated;
    }

    /**
     * Stores a coupon code as typed (trimmed, upper case). It is not checked
     * here: the discount step of CartCalculator decides what it is worth;
     * applyCoupon() checks it first.
     *
     * @throws CartException
     */
    public function setCouponCode(Cart $cart, ?string $code): Cart
    {
        $code = $code !== null ? strtoupper(trim($code)) : null;

        return $this->updateCart($cart, ['coupon_code' => $code === '' ? null : $code]);
    }

    /**
     * On login: merges the cart from the visitor's cookie into the user's
     * cart and points the cookie at the result.
     */
    public function handleLogin(User $user): void
    {
        // A staff account never takes over a guest cart: staff and customer accounts are kept apart.
        if ($user->id === null) {
            return;
        }

        // Later adds of a staff member must not go into the guest cart left behind
        if (StaffAccount::is($user)) {
            $this->cookie->forget();

            return;
        }

        $userId   = (int) $user->id;
        $publicId = $this->cookie->read();
        $guest    = $publicId !== null ? $this->carts->findOpenByPublicId($publicId) : null;

        // A cookie for another user's cart is ignored, never merged.
        if ($guest instanceof Cart && $guest->user_id !== null && $guest->user_id !== $userId) {
            $guest = null;
        }

        $cart = $guest instanceof Cart && $guest->user_id === $userId
            ? $guest
            : $this->mergeIntoUser($userId, $guest);

        if ($cart instanceof Cart) {
            $this->cookie->write($cart->public_id);
        }
    }

    /**
     * Moves a guest cart into the user's open cart and returns the user's cart.
     *
     * Without a user cart the guest cart simply becomes the user's. Otherwise
     * quantities of the same variant are summed and capped by what can be
     * bought (MAX_QUANTITY, stock), but never lowered below what the user
     * cart already had; choices made on the guest cart (e-mail, methods,
     * addresses, coupon) win; and the guest cart is deleted.
     */
    public function mergeIntoUser(int $userId, ?Cart $guest): ?Cart
    {
        if ($guest instanceof Cart && $guest->user_id !== null) {
            return $guest->user_id === $userId ? $guest : null;
        }

        $userCart = $this->carts->findOpenForUser($userId);

        if (! $guest instanceof Cart) {
            return $userCart;
        }

        if (! $userCart instanceof Cart) {
            return $this->updateCart($guest, ['user_id' => $userId]);
        }

        $this->transaction(function () use ($guest, $userCart): void {
            foreach ($this->items->forCart((int) $guest->id) as $item) {
                $this->mergeItem($userCart, $item);
            }

            $choices = [];

            foreach (['email', 'coupon_code', 'shipping_method_code', 'payment_method_code', 'shipping_address', 'billing_address', 'pickup_point'] as $field) {
                $value = $guest->toRawArray()[$field] ?? null;

                if ($value !== null) {
                    $choices[$field] = $value;
                }
            }

            $this->carts->delete($guest->id);

            if ($choices !== []) {
                $this->updateCart($userCart, $choices);
            } else {
                $this->touch($userCart);
            }
        });

        return $this->reload((int) $userCart->id);
    }

    /**
     * Deletes carts without an order that nobody touched for the configured
     * number of days (90). Their items go with them.
     *
     * @return int number of carts deleted
     */
    public function prune(?int $days = null): int
    {
        $days ??= $this->config->lifetimeDays;
        $cutoff = Time::now()->subDays($days)->toDateTimeString();

        $this->db->table('carts')
            ->where('order_id')
            ->where('updated_at <', $cutoff)
            ->delete();

        return $this->db->affectedRows();
    }

    /**
     * GDPR erasure of a customer (`customer.erased`): their carts, linked by
     * the customer id or the e-mail typed at checkout, lose the e-mail, the
     * marketing consent and the addresses, so no reminder goes out and
     * nothing personal waits for prune(). updated_at stays as it is.
     */
    public function forgetCustomer(int $customerId, string $email): void
    {
        $email   = mb_strtolower(trim($email));
        $builder = $this->db->table('carts')
            ->groupStart()
            ->where('customer_id', $customerId);

        if ($email !== '') {
            $builder->orWhere('email', $email);
        }

        $builder->groupEnd()->update([
            'email'                => null,
            'marketing_consent_at' => null,
            'shipping_address'     => null,
            'billing_address'      => null,
        ]);
    }

    /**
     * How many pieces of the variant a cart may hold.
     */
    public static function maxQuantityFor(ProductVariant $variant): int
    {
        return StockPolicy::maxQuantity($variant->track_stock, $variant->allow_backorder, $variant->stock_on_hand, $variant->isMadeToOrder());
    }

    private function mergeItem(Cart $userCart, CartItem $item): void
    {
        // A quote line moves over as it is, unless the user cart has it already.
        if ($item->inquiry_id !== null || $item->variant_id === null) {
            if ($item->inquiry_id !== null && ! $this->items->findByInquiry((int) $userCart->id, $item->inquiry_id) instanceof CartItem) {
                $this->saveItem($item->id, ['cart_id' => $userCart->id]);
            }

            return;
        }

        $variant  = $this->variants->find($item->variant_id);
        $cap      = $variant instanceof ProductVariant ? self::maxQuantityFor($variant) : 0;
        $existing = $this->items->findByVariant((int) $userCart->id, $item->variant_id);
        $current  = $existing instanceof CartItem ? $existing->quantity : 0;
        $merged   = max($current, min($current + $item->quantity, $cap));

        if ($merged < 1 || $merged === $current) {
            return;
        }

        if ($existing instanceof CartItem) {
            $this->saveItem($existing->id, ['quantity' => $merged]);
        } else {
            $this->insertItem(['cart_id' => $userCart->id, 'variant_id' => $item->variant_id, 'quantity' => $merged]);
        }
    }

    /**
     * @throws CartException
     */
    private function purchasableVariant(int $variantId): ProductVariant
    {
        $variant = $variantId > 0 ? $this->variants->find($variantId) : null;
        $product = $variant instanceof ProductVariant ? $this->products->find($variant->product_id) : null;

        if (! $variant instanceof ProductVariant || ! $product instanceof Product || ! $product->isActive()) {
            throw CartException::forVariantUnavailable();
        }

        return $variant;
    }

    /**
     * @throws CartItemNotFoundException
     */
    private function itemOf(Cart $cart, int $itemId): CartItem
    {
        $item = $itemId > 0 ? $this->items->findInCart((int) $cart->id, $itemId) : null;

        if (! $item instanceof CartItem) {
            throw CartItemNotFoundException::forItem();
        }

        return $item;
    }

    private function assertOpen(Cart $cart): void
    {
        if ($cart->isOrdered()) {
            throw CartException::forOrdered();
        }
    }

    private function assertQuantity(int $quantity): void
    {
        if ($quantity < 1 || $quantity > StockPolicy::MAX_QUANTITY) {
            throw CartException::forQuantity();
        }
    }

    private function assertStock(ProductVariant $variant, int $quantity): void
    {
        $max = self::maxQuantityFor($variant);

        if ($quantity > $max) {
            throw CartException::forStock($max);
        }
    }

    /**
     * @param array<string, mixed>|null $address
     *
     * @throws CartException
     */
    private function encodeAddress(?array $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $clean = [];

        foreach (array_keys(self::ADDRESS_RULES) as $field) {
            $value         = $address[$field] ?? '';
            $clean[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        $clean['country_code'] = strtoupper($clean['country_code']);

        $validation = service('validation', null, false);
        $rules      = [];

        foreach (self::ADDRESS_RULES as $field => $rule) {
            $rules[$field] = ['label' => 'Cart.address.' . $field, 'rules' => $rule];
        }

        if (! $validation->setRules($rules)->run($clean)) {
            throw CartException::withErrors($validation->getErrors());
        }

        return json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws CartException
     */
    private function updateCart(Cart $cart, array $data): Cart
    {
        $this->assertOpen($cart);

        if ($this->carts->update($cart->id, $data) === false) {
            throw CartException::withErrors($this->carts->errors());
        }

        return $this->reload((int) $cart->id);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertItem(array $data): int
    {
        $id = $this->items->insert($data);

        if ($id === false) {
            throw CartException::withErrors($this->items->errors());
        }

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveItem(int $itemId, array $data): void
    {
        if ($this->items->update($itemId, $data) === false) {
            throw CartException::withErrors($this->items->errors());
        }
    }

    /**
     * Marks the cart as used now, which keeps it from being pruned.
     */
    private function touch(Cart $cart): void
    {
        $this->db->table('carts')
            ->where('id', $cart->id)
            ->update(['updated_at' => Time::now()->toDateTimeString()]);
    }

    private function reload(int $cartId): Cart
    {
        $cart = $this->carts->find($cartId);
        assert($cart instanceof Cart);

        return $cart;
    }

    private function reloadItem(Cart $cart, int $itemId): CartItem
    {
        $item = $this->items->findInCart((int) $cart->id, $itemId);
        assert($item instanceof CartItem);

        return $item;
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
