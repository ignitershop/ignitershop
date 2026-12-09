<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Libraries;

use IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface;
use Override;

/**
 * The origins of the measuring tools set in Marketing › Cookies and
 * measuring, for the Content-Security-Policy (registered in the Core
 * config ContentSecurity from this domain's Registrar). Nothing without
 * tools, or when the settings cannot be read yet.
 */
class ToolsContentSecurityPolicy implements ContentSecurityPolicyProviderInterface
{
    /**
     * @return array<string, list<string>>
     */
    #[Override]
    public function contentSecurityPolicy(): array
    {
        return Tools::safeContentSecurityPolicy();
    }
}
