<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use IgniterShop\Payments\Drivers\CashOnDelivery;

/**
 * A payment driver that names the origin of its gateway page for the
 * Content-Security-Policy, like an online gateway add-on does.
 */
final class GatewayWithOrigins extends CashOnDelivery implements ContentSecurityPolicyProviderInterface
{
    /**
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array
    {
        return ['formAction' => ['https://pay.fake-gateway.test']];
    }
}
