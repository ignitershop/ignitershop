<?php

declare(strict_types=1);

namespace Tests\Support\Core;

use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use IgniterShop\Core\Contracts\ShopScriptProviderInterface;

/**
 * A domain extending the platform: origins in the Content-Security-Policy,
 * storefront scripts and view cells in the shop layout.
 */
final class FakeLayoutExtension implements ContentSecurityPolicyProviderInterface, ShopScriptProviderInterface
{
    /**
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array
    {
        // One new origin, one another provider names as well
        return [
            'scriptSrc' => ['https://widget.fake-extension.test'],
            'frameSrc'  => ['https://maps.fake-carrier.test'],
        ];
    }

    /**
     * @return list<string>
     */
    public function scripts(): array
    {
        return ['../outside.js', 'js/missing-fake-extension.js', 'js/htmx-boost.js'];
    }

    public function head(): string
    {
        return '<meta name="fake-extension" content="head">';
    }

    public function body(): string
    {
        return '<div data-fake-extension></div>';
    }
}
