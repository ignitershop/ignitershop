<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Libraries;

use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Exceptions\CartException;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Shipping\Contracts\PickupPointProviderInterface;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\PickupPointException;
use IgniterShop\Shipping\Libraries\CarrierRegistry;
use IgniterShop\Shipping\Services\ShippingService;

/**
 * The pickup point step of the checkout, for any carrier: under a chosen
 * method that needs a pickup point, the method's carrier renders its
 * picker; the point it posts is validated by the carrier and stored on
 * the cart.
 *
 * @internal
 */
final readonly class PickupPointStep
{
    /**
     * At most this many posted fields, of at most this many characters.
     */
    private const int MAX_FIELDS = 20;

    private const int MAX_LENGTH = 255;

    private CarrierRegistry $carriers;
    private ShippingService $shipping;
    private CartService $carts;

    public function __construct(?CarrierRegistry $carriers = null, ?ShippingService $shipping = null, ?CartService $carts = null)
    {
        $this->carriers = $carriers ?? new CarrierRegistry();
        $this->shipping = $shipping ?? new ShippingService();
        $this->carts    = $carts ?? new CartService();
    }

    /**
     * The step for the cart's method; '' when the method needs no point.
     *
     * @param array<string, string> $errors
     */
    public function render(Cart $cart, string $locale, array $errors = []): string
    {
        $context = $this->context($cart);

        if ($context === null) {
            return '';
        }

        [$method, $provider, $summary] = $context;
        $point                         = $cart->pickupPointMethodCode() === $method->code ? $cart->pickupPoint() : null;

        return view('IgniterShop\Checkout\Views\Shop\_pickup_point', [
            'carrier' => $provider->name(),
            'point'   => $point,
            'errors'  => $errors,
            'picker'  => $provider->picker($method, $summary, $point, url_to('checkout-pickup-point'), $locale),
        ], ['saveData' => false]);
    }

    /**
     * Validates the posted point with the method's carrier and stores it.
     *
     * @param array<array-key, mixed> $input the posted `pickup` array
     *
     * @throws CartException with the reason for the customer
     */
    public function choose(Cart $cart, array $input, string $locale): Cart
    {
        $context = $this->context($cart);

        if ($context === null) {
            throw CartException::forPickupPoint();
        }

        [$method, $provider, $summary] = $context;

        try {
            $point = $provider->validatePoint($method, self::clean($input), $summary, $locale);
        } catch (PickupPointException $e) {
            throw CartException::withErrors(['pickup_point' => $e->getMessage()]);
        }

        return $this->carts->setPickupPoint($cart, $point);
    }

    /**
     * The cart's method, its carrier as a pickup point provider and the
     * cart summary, when the method needs a point.
     *
     * @return array{ShippingMethod, PickupPointProviderInterface, CartSummary}|null
     */
    private function context(Cart $cart): ?array
    {
        $code = $cart->shipping_method_code;

        if ($code === null || $code === '') {
            return null;
        }

        $summary = (new CartCalculator())->calculate($cart)->summary;
        $quote   = $this->shipping->quote($code, $summary);
        $method  = $this->shipping->activeMethod($code);

        if (! $quote instanceof ShippingQuote || ! $quote->requiresPickupPoint() || ! $method instanceof ShippingMethod) {
            return null;
        }

        $provider = $this->carriers->pickupPointProvider((string) $quote->carrier);

        return $provider instanceof PickupPointProviderInterface ? [$method, $provider, $summary] : null;
    }

    /**
     * Only simple keys with scalar values, trimmed and cut, reach the
     * carrier.
     *
     * @param array<array-key, mixed> $input
     *
     * @return array<string, string>
     */
    private static function clean(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            if (count($clean) >= self::MAX_FIELDS) {
                break;
            }

            if (is_string($key) && preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $key) === 1 && is_scalar($value)) {
                $clean[$key] = mb_substr(trim((string) $value), 0, self::MAX_LENGTH);
            }
        }

        return $clean;
    }
}
