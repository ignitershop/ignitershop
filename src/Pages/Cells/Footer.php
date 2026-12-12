<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Cells;

use IgniterShop\Core\Libraries\PhoneLink;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\Services\StorefrontCatalog;

/**
 * The storefront footer, rendered by the shop layout on every page: the
 * seller details from the shop settings (a shop must show who sells) and
 * links to the pages marked for the footer, and to the withdrawal and
 * complaint forms.
 *
 * @internal
 */
final class Footer
{
    public function render(): string
    {
        $seller = (new SellerSettings())->all();
        $lines  = [];

        foreach ([
            $seller['street'],
            trim(($seller['zip'] ?? '') . ' ' . ($seller['city'] ?? '')),
            $seller['companyId'] === null || $seller['companyId'] === '' ? null : lang('Pages.footer.companyId', [$seller['companyId']]),
            $seller['taxId'] === null     || $seller['taxId'] === '' ? null : lang('Pages.footer.taxId', [$seller['taxId']]),
            $seller['vatId'] === null     || $seller['vatId'] === '' ? null : lang('Pages.footer.vatId', [$seller['vatId']]),
        ] as $line) {
            if ($line !== null && $line !== '') {
                $lines[] = $line;
            }
        }

        return view('IgniterShop\Pages\Views\Shop\_footer', [
            'companyName' => (string) $seller['companyName'],
            'lines'       => $lines,
            'email'       => (string) $seller['email'],
            'phone'       => (string) $seller['phone'],
            'phoneHref'   => PhoneLink::number((string) $seller['phone']),
            'links'       => (new PageService())->footerLinks(service('request')->getLocale()),
            'aboutUrl'    => trim((string) setting('About.title')) !== '' && is_string(route_to('about')) ? url_to('about') : null,
            'shopName'    => (string) setting('Shop.name'),
            'logoUrl'     => self::logoUrl(),
            'categories'  => self::categoryLinks(),
            'formLinks'   => self::formLinks(),
        ], ['saveData' => false]);
    }

    /**
     * The shop logo from Settings › Shop, when one is set and exists.
     */
    private static function logoUrl(): ?string
    {
        $logo = ltrim(trim((string) setting('Shop.logo')), '/');

        return $logo !== '' && is_file(FCPATH . $logo) ? base_url($logo) : null;
    }

    /**
     * The top categories of the storefront.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function categoryLinks(): array
    {
        $links = [];

        foreach ((new StorefrontCatalog())->topCategories(service('request')->getLocale()) as $category) {
            $links[] = ['label' => $category->name, 'url' => CategoryUrl::for($category)];
        }

        return $links;
    }

    /**
     * The online withdrawal and complaint forms (Returns) and the cookie
     * settings (Consent), when their routes exist.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function formLinks(): array
    {
        $links = [];

        foreach (['withdrawal' => 'Pages.footer.withdrawal', 'complaint' => 'Pages.footer.complaint', 'consent-settings' => 'Pages.footer.cookies'] as $route => $label) {
            $url = route_to($route);

            if (is_string($url)) {
                $links[] = ['label' => lang($label), 'url' => site_url($url)];
            }
        }

        return $links;
    }
}
