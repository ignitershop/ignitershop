<?php

declare(strict_types=1);

namespace IgniterShop\Core\Contracts;

/**
 * Adds third-party origins to the Content-Security-Policy, e.g. a carrier's
 * map widget or a measuring tool. Registered in
 * `IgniterShop\Core\Config\ContentSecurity::$sourceProviders` from a
 * domain's Registrar. The policy is global (a boosted navigation keeps the
 * policy of the first page), so the origins apply to every page.
 *
 * The policy is built while the config is loaded, which may be before the
 * database is ready (an install): an implementation must not throw and
 * returns nothing when it cannot read its settings.
 */
interface ContentSecurityPolicyProviderInterface
{
    /**
     * Origins by directive, named as the properties of
     * Config\ContentSecurityPolicy (`scriptSrc`, `connectSrc`, `imageSrc`,
     * `frameSrc`, `formAction`), e.g. `['scriptSrc' => ['https://widget.example.com']]`.
     *
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array;
}
