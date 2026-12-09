<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Contracts;

/**
 * A source of links for the footer of customer e-mails (terms, returns,
 * contact). Register an implementation in IgniterShop\Mail\Config\Mail::$linkProviders
 * (from the domain's own Config/Registrar.php); it is created without
 * constructor arguments. The footer shows them only when
 * Mail::$emailFooterLinks is on.
 */
interface EmailLinkProviderInterface
{
    /**
     * Absolute URLs of public pages only.
     *
     * @return list<array{label: string, url: string}>
     */
    public function links(string $locale): array;
}
