<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use IgniterShop\Payments\Config\Payments as PaymentsConfig;
use Override;
use ReflectionClass;

/**
 * The origins the registered payment drivers need in the
 * Content-Security-Policy, typically the gateway page a plain form is
 * redirected to (`formAction`). A driver opts in by also implementing
 * ContentSecurityPolicyProviderInterface; the others are never built.
 * Registered in the Core config ContentSecurity from this domain's
 * Registrar.
 */
class GatewayContentSecurity implements ContentSecurityPolicyProviderInterface
{
    public function __construct(private readonly ?PaymentsConfig $config = null)
    {
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    public function contentSecurityPolicy(): array
    {
        $sources = [];

        foreach ($this->providers() as $provider) {
            foreach ($provider->contentSecurityPolicy() as $directive => $origins) {
                $sources[$directive] = array_values(array_unique([...$sources[$directive] ?? [], ...$origins]));
            }
        }

        return $sources;
    }

    /**
     * @return list<ContentSecurityPolicyProviderInterface>
     */
    private function providers(): array
    {
        $providers = [];

        foreach (($this->config ?? config(PaymentsConfig::class))->drivers as $class) {
            $class = ltrim($class, '\\');

            // Checked on the class name first: only an opted-in driver is built.
            if (! class_exists($class) || ! is_subclass_of($class, ContentSecurityPolicyProviderInterface::class)) {
                continue;
            }

            $reflection  = new ReflectionClass($class);
            $constructor = $reflection->getConstructor();

            if (! $reflection->isInstantiable() || ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0)) {
                continue;
            }

            $provider = $reflection->newInstance();

            if ($provider instanceof ContentSecurityPolicyProviderInterface) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }
}
