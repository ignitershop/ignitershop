<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Libraries;

use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use IgniterShop\Core\Contracts\ShopScriptProviderInterface;
use Override;

/**
 * What the pickup point pickers of the registered carriers need on the
 * storefront: their origins in the Content-Security-Policy and their
 * scripts after the platform's own. Registered in the Core configs
 * ContentSecurity and ShopLayout from this domain's Registrar.
 */
class PickupPointAssets implements ContentSecurityPolicyProviderInterface, ShopScriptProviderInterface
{
    /**
     * @return array<string, list<string>>
     */
    #[Override]
    public function contentSecurityPolicy(): array
    {
        return (new CarrierRegistry())->contentSecurityPolicy();
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function scripts(): array
    {
        return (new CarrierRegistry())->pickupScripts();
    }
}
