<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Libraries;

use IgniterShop\Core\Libraries\ShopLocales;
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
        // A language the shop has stopped offering falls back to the default one: its pages and routes are gone
        if (! ShopLocales::isEnabled($locale)) {
            $locale = ShopLocales::default();
        }

        // The page's route of the e-mail's language, so a prefixed language gets its own slug and prefix
        $route = in_array($locale, ShopLocales::prefixed(), true) ? ShopLocales::routeName($locale, 'page') : 'page';

        foreach (self::CODES as $code) {
            $page = $service->publishedByCode($code, $locale);

            if ($page !== null) {
                $links[] = ['label' => $page->title, 'url' => url_to($route, $page->slug)];
            }
        }

        return $links;
    }
}
