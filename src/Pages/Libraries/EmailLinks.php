<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Libraries;

use IgniterShop\Mail\Contracts\EmailLinkProviderInterface;
use IgniterShop\Pages\Services\PageService;

/**
 * The terms, the returns (withdrawal) and the contact pages for the footer
 * of customer e-mails, those that are published.
 */
class EmailLinks implements EmailLinkProviderInterface
{
    /**
     * Codes of the pages, in order.
     */
    private const array CODES = ['terms', 'withdrawal', 'contact'];

    public function links(string $locale): array
    {
        $service = new PageService();
        $links   = [];

        foreach (self::CODES as $code) {
            $page = $service->publishedByCode($code, $locale);

            if ($page !== null) {
                $links[] = ['label' => $page->title, 'url' => url_to('page', $page->slug)];
            }
        }

        return $links;
    }
}
