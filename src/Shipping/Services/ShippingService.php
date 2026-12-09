<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Services;

use IgniterShop\Shipping\Contracts\CarrierDriverInterface;
use IgniterShop\Shipping\Contracts\PickupPointDriverInterface;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\InvalidDriverException;
use IgniterShop\Shipping\Libraries\ShippingDriverFactory;
use IgniterShop\Shipping\Models\ShippingMethodModel;

/**
 * Public entry point of the domain for Cart and Checkout.
 *
 * @internal
 */
final readonly class ShippingService
{
    private ShippingMethodModel $methods;
    private ShippingDriverFactory $drivers;

    public function __construct(?ShippingMethodModel $methods = null, ?ShippingDriverFactory $drivers = null)
    {
        $this->methods = $methods ?? model(ShippingMethodModel::class, false);
        $this->drivers = $drivers ?? new ShippingDriverFactory();
    }

    /**
     * Active methods that can ship this cart, with their prices.
     *
     * @return list<ShippingQuote>
     */
    public function availableFor(CartSummary $cart): array
    {
        $quotes = [];

        foreach ($this->methods->findActive() as $method) {
            $quote = $this->quoteMethod($method, $cart);

            if ($quote instanceof ShippingQuote) {
                $quotes[] = $quote;
            }
        }

        return $quotes;
    }

    /**
     * Quote one method by code, e.g. to re-check the method saved on a cart.
     * Returns null when the method is unknown, inactive or unavailable.
     */
    public function quote(string $code, CartSummary $cart): ?ShippingQuote
    {
        $method = $this->methods->findActiveByCode($code);

        return $method instanceof ShippingMethod ? $this->quoteMethod($method, $cart) : null;
    }

    /**
     * The active method with this code, unquoted (no cart); null when it
     * is unknown or inactive.
     */
    public function activeMethod(string $code): ?ShippingMethod
    {
        return $this->methods->findActiveByCode($code);
    }

    /**
     * The method with this code, active or not, e.g. the method of a
     * placed order.
     */
    public function method(string $code): ?ShippingMethod
    {
        /** @var ShippingMethod|null $method */
        $method = $this->methods->useFallbackLocale()->where('code', $code)->first();

        return $method;
    }

    /**
     * Every method, active or not, as code => name in the current locale,
     * in display order. For admin screens that refer to shipping methods.
     *
     * @return array<string, string>
     */
    public function methodNames(): array
    {
        $names = [];

        foreach ($this->methods->useFallbackLocale()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll() as $method) {
            $names[$method->code] = $method->name();
        }

        return $names;
    }

    private function quoteMethod(ShippingMethod $method, CartSummary $cart): ?ShippingQuote
    {
        try {
            $driver = $this->drivers->make($method->driverCode());
        } catch (InvalidDriverException $e) {
            // A misconfigured method must not break checkout for the others.
            log_message('error', 'Shipping method {code}: {message}', [
                'code'    => $method->code,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        // The destination country only matters when the driver delivers
        // to an address; a pickup has no destination.
        if (! $method->acceptsCart($cart, $driver->requiresAddress()) || ! $driver->isAvailable($method, $cart)) {
            return null;
        }

        return new ShippingQuote(
            code: $method->code,
            name: $method->name(),
            description: $method->description(),
            priceGross: $driver->priceGross($method, $cart),
            requiresAddress: $driver->requiresAddress(),
            freeFromGross: $method->freeFromGross(),
            carrier: $driver instanceof CarrierDriverInterface ? $driver->carrier() : null,
            pickupPoint: $driver instanceof PickupPointDriverInterface,
        );
    }
}
