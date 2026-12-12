<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Services;

use IgniterShop\Payments\Contracts\ConfigurablePaymentDriverInterface;
use IgniterShop\Payments\Contracts\OnlinePaymentDriverInterface;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\InvalidDriverException;
use IgniterShop\Payments\Exceptions\UnknownPaymentMethodException;
use IgniterShop\Payments\Libraries\PaymentDriverFactory;
use IgniterShop\Payments\Models\PaymentMethodModel;

/**
 * Public entry point of the domain for Cart, Checkout and Orders.
 *
 * @internal
 */
final readonly class PaymentService
{
    private PaymentMethodModel $methods;
    private PaymentDriverFactory $drivers;

    public function __construct(?PaymentMethodModel $methods = null, ?PaymentDriverFactory $drivers = null)
    {
        $this->methods = $methods ?? model(PaymentMethodModel::class, false);
        $this->drivers = $drivers ?? new PaymentDriverFactory();
    }

    /**
     * Active payment methods in display order, limited to those that can be
     * combined with the shipping method when one is given. Methods with an
     * invalid driver or an unconfigured one (no gateway credentials, no
     * bank account) are left out; the invalid ones are logged.
     *
     * @return list<PaymentOption>
     */
    public function available(?string $shippingCode = null): array
    {
        $options = [];

        foreach ($this->methods->findActive() as $method) {
            $option = $this->option($method);

            if ($option instanceof PaymentOption && $option->allowsShipping($shippingCode)) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * One active method by code, e.g. to re-check the method saved on a cart.
     * With a shipping method given, null also when the two cannot be combined.
     */
    public function find(string $code, ?string $shippingCode = null): ?PaymentOption
    {
        $method = $this->methods->findActiveByCode($code);
        $option = $method instanceof PaymentMethod ? $this->option($method) : null;

        return $option instanceof PaymentOption && $option->allowsShipping($shippingCode) ? $option : null;
    }

    /**
     * Starts the payment of a placed order with the given method.
     *
     * @throws InvalidDriverException
     * @throws UnknownPaymentMethodException
     */
    public function start(string $code, PaymentContext $context): PaymentInstruction
    {
        $method = $this->methods->findActiveByCode($code);

        if (! $method instanceof PaymentMethod) {
            throw UnknownPaymentMethodException::forCode($code);
        }

        $driver = $this->drivers->make($method->driverCode());

        // The same rule as at the cart: a method that is not offered cannot be started.
        if ($driver instanceof ConfigurablePaymentDriverInterface && ! $driver->isConfigured()) {
            throw UnknownPaymentMethodException::forCode($code);
        }

        return $driver->start($method, $context);
    }

    /**
     * A method by code, active or not, with its online driver; null when
     * the method does not exist or is not paid through a gateway.
     *
     * @return array{method: PaymentMethod, driver: OnlinePaymentDriverInterface}|null
     */
    public function online(string $code): ?array
    {
        $method = $this->methods->findByCode($code);

        if (! $method instanceof PaymentMethod) {
            return null;
        }

        try {
            $driver = $this->drivers->make($method->driverCode());
        } catch (InvalidDriverException) {
            return null;
        }

        return $driver instanceof OnlinePaymentDriverInterface ? ['method' => $method, 'driver' => $driver] : null;
    }

    /**
     * Whether an order paid with the method (active or not) must be paid
     * before it ships. False when the method no longer exists or its
     * driver is broken, so such orders are never released automatically.
     * The "To process" and "To ship" lists of the admin use the same rule
     * (prepaymentCodes()).
     */
    public function requiresPrepayment(string $code): bool
    {
        $method = $this->methods->findByCode($code);

        if (! $method instanceof PaymentMethod) {
            return false;
        }

        try {
            return $this->drivers->make($method->driverCode())->requiresPrepayment();
        } catch (InvalidDriverException) {
            return false;
        }
    }

    /**
     * Codes of the methods (active or not) that must be paid before the
     * order ships, the same rule as requiresPrepayment() for every method
     * at once: one query, and a broken driver counts as not prepaid.
     *
     * @return list<string>
     */
    public function prepaymentCodes(): array
    {
        $rows  = $this->methods->builder()->select('code, driver')->get()->getResultArray();
        $known = [];
        $codes = [];

        foreach ($rows as $row) {
            $driver = (string) $row['driver'];

            if (! isset($known[$driver])) {
                try {
                    $known[$driver] = $this->drivers->make($driver)->requiresPrepayment();
                } catch (InvalidDriverException) {
                    $known[$driver] = false;
                }
            }

            if ($known[$driver]) {
                $codes[] = (string) $row['code'];
            }
        }

        return $codes;
    }

    private function option(PaymentMethod $method): ?PaymentOption
    {
        try {
            $driver = $this->drivers->make($method->driverCode());
        } catch (InvalidDriverException $e) {
            // A misconfigured method must not break checkout for the others.
            log_message('error', 'Payment method {code}: {message}', [
                'code'    => $method->code,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        // A gateway without its credentials, a bank transfer without an
        // account, cannot take payments.
        if ($driver instanceof ConfigurablePaymentDriverInterface && ! $driver->isConfigured()) {
            return null;
        }

        return new PaymentOption(
            code: $method->code,
            name: $method->name(),
            description: $method->description(),
            feeGross: $driver->feeGross($method),
            isOnline: $driver->isOnline(),
            allowedShippingCodes: $method->allowedShippingCodes(),
        );
    }
}
