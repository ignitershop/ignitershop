<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\CartLineInput;
use IgniterShop\Cart\Data\CartTotals;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\DiscountUnavailableException;
use IgniterShop\Cart\Libraries\CartLineReader;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\InsufficientStockException;
use IgniterShop\Catalog\Libraries\StockReference;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Core\Libraries\ShopCurrency;
use IgniterShop\Core\Libraries\StaffAccount;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Data\CheckoutData;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderHistoryEntry;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\CartAlreadyOrderedException;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderHistoryModel;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Exceptions\UnknownPaymentMethodException;
use IgniterShop\Payments\Services\PaymentService;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Data\ShippingQuote;
use InvalidArgumentException;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * Turns a cart into an order, all in one transaction:
 *
 *  1. allocate the order number; the locked sequence row also makes
 *     concurrent placements (and their customer lookups) wait in line
 *  2. lock the cart and refuse one that already has an order
 *  3. recompute the totals with CartCalculator from live catalog data;
 *     nothing stored on the cart or sent by the browser is trusted
 *  4. refuse an empty cart, unavailable lines, a missing or unavailable
 *     shipping or payment method, a missing address the method needs, and
 *     a coupon code on the cart that no longer applies
 *  5. find or create the customer, link the signed-in user, record consent
 *  6. take tracked stock with a guarded update; one short line fails all
 *  7. write the order (with whether the seller is a VAT payer and the
 *     applied discounts), its lines, the first history row and the pending
 *     payment, record the discounts' usage (the provider checks their
 *     limits again under a row lock), start the payment and close the cart
 *
 * After the commit it fires `order.placed` with the Order.
 *
 * @internal
 */
final readonly class OrderPlacementService
{
    use RunsInTransaction;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private OrderNumberGenerator $numbers;
    private CartLineReader $reader;
    private CartCalculator $calculator;
    private CustomerService $customers;
    private PaymentService $payments;
    private OrderModel $orders;
    private OrderItemModel $items;
    private OrderHistoryModel $history;
    private PaymentModel $paymentRows;
    private StockService $stock;

    public function __construct(
        ?OrderNumberGenerator $numbers = null,
        ?CartLineReader $reader = null,
        ?CartCalculator $calculator = null,
        ?CustomerService $customers = null,
        ?PaymentService $payments = null,
    ) {
        $this->db          = db_connect();
        $this->numbers     = $numbers ?? new OrderNumberGenerator($this->db);
        $this->reader      = $reader ?? new CartLineReader($this->db);
        $this->payments    = $payments ?? new PaymentService();
        $this->calculator  = $calculator ?? new CartCalculator(payments: $this->payments);
        $this->customers   = $customers ?? new CustomerService();
        $this->orders      = model(OrderModel::class, false);
        $this->items       = model(OrderItemModel::class, false);
        $this->history     = model(OrderHistoryModel::class, false);
        $this->paymentRows = model(PaymentModel::class, false);
        $this->stock       = new StockService($this->db);
    }

    /**
     * @throws CartAlreadyOrderedException when the cart already became an order
     * @throws OrderException              when the order cannot be placed (translated messages per field)
     */
    public function place(Cart $cart, CheckoutData $data): Order
    {
        if (! $data->termsAccepted || trim($data->termsVersion) === '') {
            throw OrderException::forTerms();
        }

        if ($cart->order_id !== null) {
            throw new CartAlreadyOrderedException($cart->order_id);
        }

        // Staff and customer accounts are kept apart: the checkout filter
        // turns staff away, this is the backstop for any other caller.
        if ($data->userId !== null) {
            $user = auth()->getProvider()->findById($data->userId);

            if ($user instanceof User && StaffAccount::is($user)) {
                throw OrderException::forStaffAccount();
            }
        }

        $orderId = $this->transaction($this->db, fn (): int => $this->placeLocked((int) $cart->id, $cart->coupon_code, $data));

        $order = $this->orders->find($orderId);
        assert($order instanceof Order);

        Events::trigger('order.placed', $order);

        return $order;
    }

    private function placeLocked(int $cartId, ?string $couponCode, CheckoutData $data): int
    {
        $now    = Time::now();
        $number = $this->numbers->next($now);

        $lockedPoint = $this->lockOpenCart($cartId);

        $inputs = $this->reader->read($cartId, $data->locale);
        $totals = $this->calculator->calculateLines(
            $inputs,
            $data->shippingMethodCode,
            $data->paymentMethodCode,
            $couponCode,
            $data->shippingAddress['country_code'] ?? null,
            $data->email,
            $data->userId,
        );

        [$shipping, $payment] = $this->assertPlaceable($totals, $data);

        // The customer saw the coupon's discount; never place the order
        // silently without it.
        if ($couponCode !== null && $totals->couponError() !== null) {
            throw OrderException::withErrors(['coupon_code' => $totals->couponError()]);
        }

        $shippingAddress = $shipping->requiresAddress ? $data->shippingAddress : null;
        $pickupPoint     = $shipping->requiresPickupPoint() ? $this->assertPickupPoint($shipping, $lockedPoint) : null;
        $customer        = $this->customer($data);

        $publicId = (new Uuid())->ulid()->toBase32();

        $orderId = $this->insert($this->orders, [
            'public_id'            => $publicId,
            'number'               => $number,
            'customer_id'          => $customer->id,
            'user_id'              => $data->userId,
            'email'                => $data->email,
            'phone'                => $data->phone,
            'status'               => Status::Pending->value,
            'payment_status'       => PaymentStatus::Pending->value,
            'locale'               => $data->locale,
            'currency'             => ShopCurrency::code(),
            'subtotal_gross'       => $totals->subtotalGross,
            'discount_gross'       => $totals->discountGross,
            'discounts'            => $totals->discounts === [] ? null : self::json($totals->discounts),
            'shipping_gross'       => $totals->shippingGross,
            'payment_fee_gross'    => $totals->paymentFeeGross,
            'total_gross'          => $totals->totalGross,
            'total_vat'            => $totals->totalVat,
            'vat_breakdown'        => self::json($totals->vatBreakdownArray()),
            'seller_vat_payer'     => $totals->vatPayer ? 1 : 0,
            'billing_address'      => self::json($data->billingSnapshot()),
            'shipping_address'     => $shippingAddress === null ? null : self::json($shippingAddress),
            'pickup_point'         => $pickupPoint === null ? null : self::json($pickupPoint->toArray()),
            'shipping_method_code' => $shipping->code,
            'shipping_method_name' => $shipping->name,
            'payment_method_code'  => $payment->code,
            'payment_method_name'  => $payment->name,
            'coupon_code'          => $totals->appliedCouponCode(),
            'note'                 => $data->note !== null && trim($data->note) !== '' ? trim($data->note) : null,
            'terms_version'        => $data->termsVersion,
            'terms_accepted_at'    => $now->toDateTimeString(),
            'ip_address'           => $data->ipAddress,
            'placed_at'            => $now->toDateTimeString(),
        ]);

        $deducted = $this->takeStock($totals->lines, $inputs, StockReference::order($orderId, $number));

        foreach ($totals->lines as $line) {
            $this->insert($this->items, [
                'order_id'           => $orderId,
                'variant_id'         => $line->variantId,
                'sku'                => $line->sku,
                'name'               => $line->name,
                'variant_label'      => $line->variantLabel,
                'personalization'    => $line->personalization,
                'unit_price_gross'   => $line->unitPriceGross,
                'quantity'           => $line->quantity,
                'vat_rate'           => $line->vatRate,
                'line_total_gross'   => $line->lineTotalGross,
                'line_vat'           => $line->lineVat,
                'discount_gross'     => $line->discountGross,
                'stock_deducted'     => in_array($line->itemId, $deducted, true) ? 1 : 0,
                'is_made_to_measure' => self::isMadeToMeasure($line) ? 1 : 0,
                'lead_time_days'     => ($line->madeToOrder || $line->inquiryId !== null) && $line->leadTimeDays !== null && $line->leadTimeDays > 0 ? $line->leadTimeDays : null,
                'inquiry_id'         => $line->inquiryId,
            ]);
        }

        $this->insert($this->history, [
            'order_id'    => $orderId,
            'field'       => OrderHistoryEntry::FIELD_STATUS,
            'from_status' => null,
            'to_status'   => Status::Pending->value,
            'user_id'     => $data->userId,
        ]);

        $this->redeemDiscounts($totals, $orderId, $data);

        $this->startPayment($orderId, $publicId, $number, $totals->totalGross, $payment->code, $data);

        $this->db->table('carts')
            ->where('id', $cartId)
            ->update([
                'order_id'    => $orderId,
                'customer_id' => $customer->id,
                'updated_at'  => $now->toDateTimeString(),
            ]);

        return $orderId;
    }

    /**
     * Records the use of the applied discounts; a limit reached by another
     * order meanwhile fails the whole placement.
     *
     * @throws OrderException
     */
    private function redeemDiscounts(CartTotals $totals, int $orderId, CheckoutData $data): void
    {
        if ($totals->discountResult->discounts === []) {
            return;
        }

        $context = new DiscountContext(
            $totals->lines,
            $totals->summary,
            $totals->shippingGross + $totals->shippingDiscountGross,
            $totals->shipping?->code,
            $totals->appliedCouponCode(),
            $data->email,
            $data->userId,
        );

        try {
            $this->calculator->discountProvider()->redeem($totals->discountResult, $orderId, $context);
        } catch (DiscountUnavailableException $e) {
            throw OrderException::withErrors(['coupon_code' => $e->getMessage()]);
        }
    }

    /**
     * Locks the cart row until the commit; a cart with an order is refused.
     *
     * @return array<string, mixed>|null the pickup point stored on the cart
     */
    private function lockOpenCart(int $cartId): ?array
    {
        $result = $this->db->query(
            'SELECT order_id, pickup_point FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable('carts')) . ' WHERE id = ? FOR UPDATE',
            [$cartId],
        );
        $row = $result instanceof BaseResult ? $result->getRowArray() : null;

        if ($row === null) {
            throw OrderException::forEmptyCart();
        }

        if ($row['order_id'] !== null) {
            throw new CartAlreadyOrderedException((int) $row['order_id']);
        }

        $point = is_string($row['pickup_point'] ?? null) ? json_decode($row['pickup_point'], true) : null;

        return is_array($point) ? $point : null;
    }

    /**
     * The snapshot of the pickup point for a method that needs one: the
     * point on the cart must be of the method's carrier and chosen for
     * this very method.
     *
     * @param array<string, mixed>|null $point
     *
     * @throws OrderException
     */
    private function assertPickupPoint(ShippingQuote $shipping, ?array $point): PickupPoint
    {
        $snapshot = PickupPoint::fromArray($point);

        if (
            ! $snapshot instanceof PickupPoint
            || $snapshot->carrier !== $shipping->carrier
            || ($point['shipping_method_code'] ?? null) !== $shipping->code
        ) {
            throw OrderException::forPickupPoint();
        }

        return $snapshot;
    }

    /**
     * @return array{ShippingQuote, PaymentOption}
     *
     * @throws OrderException
     */
    private function assertPlaceable(CartTotals $totals, CheckoutData $data): array
    {
        if ($totals->isEmpty()) {
            throw OrderException::forEmptyCart();
        }

        if ($totals->hasUnavailableLines()) {
            throw OrderException::forUnavailableLines();
        }

        if (! $totals->shipping instanceof ShippingQuote) {
            throw OrderException::forShippingMethod();
        }

        if (! $totals->payment instanceof PaymentOption) {
            throw OrderException::forPaymentMethod();
        }

        if ($totals->shipping->requiresAddress && $data->shippingAddress === null) {
            throw OrderException::forShippingAddress();
        }

        return [$totals->shipping, $totals->payment];
    }

    /**
     * The customer the order belongs to. A signed-in user's own customer
     * record wins; otherwise the guest customer of the checkout e-mail,
     * created when there is none, and linked to the user when their
     * verified e-mail matches (CustomerService decides). A customer linked
     * to an account is never picked by the typed e-mail alone: anyone can
     * type it, so the order would land in someone else's account. Marketing
     * consent is recorded only for a customer created here or owned by the
     * user.
     *
     * @throws OrderException
     */
    private function customer(CheckoutData $data): Customer
    {
        try {
            $user = $data->userId !== null ? auth()->getProvider()->findById($data->userId) : null;
            $user = $user instanceof User ? $user : null;

            $customer = $user instanceof User
                ? (model(CustomerModel::class, false)->findByUserId((int) $user->id) ?? $this->customers->linkUser($user))
                : null;

            $created = false;

            if (! $customer instanceof Customer) {
                $created  = ! model(CustomerModel::class, false)->findByEmail($data->email) instanceof Customer;
                $customer = $this->customers->findOrCreateGuestForEmail($data->email, $data->customerDetails());

                if ($user instanceof User && $customer->isGuest()) {
                    $customer = $this->customers->linkUser($user) ?? $customer;
                }
            }

            // Anyone can type any e-mail at checkout: consent is recorded only
            // for a customer this order created or one the signed-in user owns.
            $owned = $user instanceof User && $customer->user_id === (int) $user->id;

            if ($data->marketingConsent && ($created || $owned)) {
                $customer = $this->customers->recordMarketingConsent((int) $customer->id, true);
            }
        } catch (CustomerException $e) {
            throw OrderException::withErrors($e->getErrors() !== [] ? $e->getErrors() : ['email' => $e->getMessage()]);
        }

        return $customer;
    }

    /**
     * Takes the pieces of every tracked variant from stock, through
     * StockService (one recorded movement per line). Without backorders
     * the change is guarded, so stock never goes below zero: when it is
     * refused, someone else bought the last pieces and the whole order
     * fails. A made-to-order variant is made for the order; its stock is
     * left alone.
     *
     * @param list<CartLine>      $lines
     * @param list<CartLineInput> $inputs
     *
     * @return list<int> item ids of the lines whose stock was taken
     *
     * @throws OrderException
     */
    private function takeStock(array $lines, array $inputs, StockReference $reference): array
    {
        $byItem = [];

        foreach ($inputs as $input) {
            $byItem[$input->itemId] = $input;
        }

        $deducted = [];

        foreach ($lines as $line) {
            $input = $byItem[$line->itemId] ?? null;

            if (! $input instanceof CartLineInput || ! $input->trackStock || $input->madeToOrder || $line->variantId === null) {
                continue;
            }

            try {
                $this->stock->adjust(
                    $line->variantId,
                    -$line->quantity,
                    StockReason::Order,
                    $reference,
                    floor: $input->allowBackorder ? null : 0,
                );
            } catch (InsufficientStockException|InvalidArgumentException) {
                throw OrderException::forStock($line->name);
            }

            $deducted[] = $line->itemId;
        }

        return $deducted;
    }

    /**
     * Writes the pending payment and starts it with the payment driver;
     * what the driver returns (offline instructions, a gateway reference)
     * is kept on the payment.
     */
    private function startPayment(int $orderId, string $publicId, string $number, int $amount, string $methodCode, CheckoutData $data): void
    {
        $paymentId = $this->insert($this->paymentRows, [
            'order_id'            => $orderId,
            'payment_method_code' => $methodCode,
            'type'                => Payment::TYPE_PAYMENT,
            'amount'              => $amount,
            'status'              => PaymentStatus::Pending->value,
        ]);

        try {
            $instruction = $this->payments->start($methodCode, new PaymentContext(
                orderPublicId: $publicId,
                orderNumber: $number,
                amountGross: $amount,
                email: $data->email,
                locale: $data->locale,
            ));
        } catch (UnknownPaymentMethodException) {
            // Not offered any more (no account) between the check and the start
            throw OrderException::forPaymentMethod();
        }

        $this->paymentRows->update($paymentId, [
            'provider_reference' => $instruction->providerReference,
            'payload'            => self::json(self::instructionPayload($instruction)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function instructionPayload(PaymentInstruction $instruction): array
    {
        return [
            'type'         => $instruction->type,
            'message_key'  => $instruction->messageKey,
            'details'      => $instruction->details,
            'redirect_url' => $instruction->redirectUrl,
        ];
    }

    /**
     * A quoted line is made to measure by definition; a catalog line when
     * its product is flagged.
     */
    private static function isMadeToMeasure(CartLine $line): bool
    {
        if ($line->inquiryId !== null) {
            return true;
        }

        return $line->variantId !== null && (new ProductService())->isVariantMadeToMeasure($line->variantId);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws OrderException
     */
    private function insert(OrderHistoryModel|OrderItemModel|OrderModel|PaymentModel $model, array $row): int
    {
        $id = $model->insert($row);

        if ($id === false) {
            throw OrderException::withErrors($model->errors());
        }

        return (int) $id;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
