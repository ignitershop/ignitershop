<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Libraries;

use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Contracts\CarrierDriverInterface;
use IgniterShop\Shipping\Contracts\CarrierInterface;
use IgniterShop\Shipping\Contracts\PickupPointProviderInterface;
use IgniterShop\Shipping\Contracts\ShipmentProviderInterface;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\InvalidDriverException;
use ReflectionClass;

/**
 * The carriers of `Config\Shipping::$carriers` (code => class). Only
 * instantiable CarrierInterface classes without required constructor
 * arguments whose code() equals their key are used; anything else is
 * logged and left out, so one broken carrier integration cannot break the shop.
 */
class CarrierRegistry
{
    /**
     * @var array<string, CarrierInterface>|null
     */
    private ?array $carriers = null;

    private readonly ShippingConfig $config;
    private readonly ShippingDriverFactory $drivers;

    public function __construct(?ShippingConfig $config = null, ?ShippingDriverFactory $drivers = null)
    {
        $this->config  = $config ?? config(ShippingConfig::class);
        $this->drivers = $drivers ?? new ShippingDriverFactory($this->config);
    }

    /**
     * Every usable carrier by code.
     *
     * @return array<string, CarrierInterface>
     */
    public function all(): array
    {
        if ($this->carriers !== null) {
            return $this->carriers;
        }

        $this->carriers = [];

        foreach ($this->config->carriers as $code => $class) {
            $carrier = self::make($class);

            if (! $carrier instanceof CarrierInterface || $carrier->code() !== $code) {
                log_message('error', 'Carrier {code}: {class} is not a usable CarrierInterface with that code.', ['code' => $code, 'class' => $class]);

                continue;
            }

            $this->carriers[$code] = $carrier;
        }

        return $this->carriers;
    }

    public function get(string $code): ?CarrierInterface
    {
        return $this->all()[$code] ?? null;
    }

    public function shipmentProvider(string $code): ?ShipmentProviderInterface
    {
        $carrier = $this->get($code);

        return $carrier instanceof ShipmentProviderInterface ? $carrier : null;
    }

    public function pickupPointProvider(string $code): ?PickupPointProviderInterface
    {
        $carrier = $this->get($code);

        return $carrier instanceof PickupPointProviderInterface ? $carrier : null;
    }

    /**
     * Code of the carrier the method's driver belongs to, or null (e.g.
     * personal pickup, or a broken driver).
     */
    public function carrierCodeOf(ShippingMethod $method): ?string
    {
        try {
            $driver = $this->drivers->make($method->driverCode());
        } catch (InvalidDriverException) {
            return null;
        }

        return $driver instanceof CarrierDriverInterface ? $driver->carrier() : null;
    }

    public function forMethod(ShippingMethod $method): ?CarrierInterface
    {
        $code = $this->carrierCodeOf($method);

        return $code !== null ? $this->get($code) : null;
    }

    /**
     * Name of a carrier for screens; the code when it is not registered
     * (any more).
     */
    public function name(string $code): string
    {
        return $this->get($code)?->name() ?? $code;
    }

    /**
     * The origins every pickup point provider needs, by CSP directive, for
     * the app's Content-Security-Policy.
     *
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array
    {
        $sources = [];

        foreach ($this->all() as $carrier) {
            if (! $carrier instanceof PickupPointProviderInterface) {
                continue;
            }

            foreach ($carrier->contentSecurityPolicy() as $directive => $origins) {
                foreach ($origins as $origin) {
                    // Only plain https origins (no keywords, no wildcards
                    // beyond a subdomain one) can come from a carrier.
                    if (preg_match('~\Ahttps://(\*\.)?[a-z0-9.-]+(:\d+)?\z~', $origin) === 1 && ! in_array($origin, $sources[$directive] ?? [], true)) {
                        $sources[$directive][] = $origin;
                    }
                }
            }
        }

        return $sources;
    }

    /**
     * Picker scripts of every pickup point provider (paths under
     * public/assets), for the storefront bundle.
     *
     * @return list<string>
     */
    public function pickupScripts(): array
    {
        $scripts = [];

        foreach ($this->all() as $carrier) {
            if ($carrier instanceof PickupPointProviderInterface) {
                foreach ($carrier->scripts() as $script) {
                    if (preg_match('~\A[a-z0-9_/.-]+\.js\z~', $script) === 1 && ! str_contains($script, '..')) {
                        $scripts[] = $script;
                    }
                }
            }
        }

        return array_values(array_unique($scripts));
    }

    private static function make(string $class): ?CarrierInterface
    {
        $class = ltrim($class, '\\');

        if ($class === '' || ! class_exists($class) || ! is_subclass_of($class, CarrierInterface::class)) {
            return null;
        }

        $reflection  = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        if (! $reflection->isInstantiable() || ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0)) {
            return null;
        }

        $carrier = $reflection->newInstance();

        return $carrier instanceof CarrierInterface ? $carrier : null;
    }
}
