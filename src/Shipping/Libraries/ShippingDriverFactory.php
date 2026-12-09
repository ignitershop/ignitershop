<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Libraries;

use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Contracts\ShippingDriverInterface;
use IgniterShop\Shipping\Exceptions\InvalidDriverException;
use ReflectionClass;

/**
 * Turns a `driver` column value, a code of `Config\Shipping::$drivers`,
 * into a driver instance. Only registered codes whose class is
 * instantiable, implements ShippingDriverInterface and has no required
 * constructor arguments are accepted; nothing else is ever constructed.
 *
 * @internal
 */
final class ShippingDriverFactory
{
    /**
     * @var array<string, ShippingDriverInterface>
     */
    private array $instances = [];

    private readonly ShippingConfig $config;

    public function __construct(?ShippingConfig $config = null)
    {
        $this->config = $config ?? config(ShippingConfig::class);
    }

    /**
     * @throws InvalidDriverException
     */
    public function make(string $code): ShippingDriverInterface
    {
        if (isset($this->instances[$code])) {
            return $this->instances[$code];
        }

        $class = ltrim($this->config->drivers[$code] ?? '', '\\');

        // is_subclass_of() with a string checks the interface before anything
        // is constructed; class_exists() only autoloads, it never instantiates.
        if ($class === '' || ! class_exists($class) || ! is_subclass_of($class, ShippingDriverInterface::class)) {
            throw InvalidDriverException::forCode($code);
        }

        $reflection  = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        if (! $reflection->isInstantiable() || ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0)) {
            throw InvalidDriverException::forCode($code);
        }

        $driver = $reflection->newInstance();

        if (! $driver instanceof ShippingDriverInterface) {
            throw InvalidDriverException::forCode($code);
        }

        return $this->instances[$code] = $driver;
    }

    /**
     * Every usable registered driver: code => label. A broken entry is
     * logged and left out, so it cannot break the admin.
     *
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [];

        foreach (array_keys($this->config->drivers) as $code) {
            try {
                $labels[$code] = $this->make($code)->label();
            } catch (InvalidDriverException $e) {
                log_message('error', 'Shipping driver {code}: {message}', ['code' => $code, 'message' => $e->getMessage()]);
            }
        }

        return $labels;
    }
}
