<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;

/**
 * Who adds origins to the platform's Content-Security-Policy (built in
 * IgniterShop\Core\Config\Registrar::ContentSecurityPolicy()). A domain
 * appends its provider from its Registrar:
 *
 *     public static function ContentSecurity(): array
 *     {
 *         return ['sourceProviders' => [['class' => MyWidgetSources::class, 'order' => 30]]];
 *     }
 *
 * The list is appended to (Registrar array_merge). Providers are asked by
 * `order` (lower first, 100 when left out or when the entry is just the
 * class name), so the policy does not depend on the order the domains are
 * discovered in; an origin two providers name appears once, where it
 * first appeared.
 */
class ContentSecurity extends BaseConfig
{
    /**
     * @var list<array{class: class-string<ContentSecurityPolicyProviderInterface>, order?: int}|class-string<ContentSecurityPolicyProviderInterface>>
     */
    public array $sourceProviders = [];
}
