<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Cells;

use IgniterShop\Cart\Services\CartService;
use IgniterShop\Core\Libraries\PhoneLink;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Libraries\LanguageSwitcher;
use IgniterShop\Shop\Services\MenuSettings;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\MenuItem;

/**
 * The storefront header, rendered by the shop layout on every page:
 * top categories, the cart with its item count and the account links.
 *
 * @internal
 */
final class Header
{
    /**
     * @param array{categoryId?: int|string|null} $params the category of the page being shown: its own, or a product's main one
     */
    public function render(array $params = []): string
    {
        $cartService = new CartService();
        $cart        = $cartService->current(); // never creates a cart
        $cartCount   = 0;

        if ($cart !== null) {
            foreach ($cartService->items($cart) as $item) {
                $cartCount += (int) $item->quantity;
            }
        }

        $user   = auth()->user();
        $config = config(Shop::class);
        // Settings › Shop, else the config default; the file's own size keeps the header from jumping
        $logo = ltrim(trim((string) setting('Shop.logo')), '/');
        $size = $logo !== '' && is_file(FCPATH . $logo) ? self::imageSize(FCPATH . $logo) : [];

        $catalog    = new StorefrontCatalog();
        $categoryId = (int) ($params['categoryId'] ?? 0);
        $menu       = (new MenuSettings())->items(
            $catalog->navigation(service('request')->getLocale()),
            current_url(),
            $categoryId > 0 ? $catalog->categoryTrailIds($categoryId) : [],
        );

        $accountLinks = [];
        $isStaff      = $user !== null && $user->can('admin.access');

        // Without the profile route (the filter's test too) staff keep the customer links
        if ($isStaff && is_string(route_to('admin-profile'))) {
            // Staff have no customer account (no orders, no wishlist): the admin and their profile there
            $accountLinks = [
                ['label' => lang('Shop.nav.admin'), 'url' => url_to('admin-dashboard')],
                ['label' => lang('Shop.nav.myProfile'), 'url' => url_to('admin-profile')],
            ];
        } elseif ($user !== null) {
            // A route (wishlist) may be missing: route_to() then returns false
            foreach (['account' => 'myAccount', 'account-orders' => 'orders', 'wishlist' => 'wishlist'] as $route => $label) {
                if (is_string(route_to($route))) {
                    $accountLinks[] = ['label' => lang('Shop.nav.' . $label), 'url' => url_to($route)];
                }
            }
        }

        $checkout = self::isCheckout();

        return view('IgniterShop\Shop\Views\Shop\_header', [
            'shopName'     => (string) setting('Shop.name'),
            'logoUrl'      => $logo === '' ? null : base_url($logo),
            'logoWidth'    => $size[0] ?? $config->logoWidth,
            'logoHeight'   => $size[1] ?? $config->logoHeight,
            'menu'         => $menu,
            'rightMenu'    => array_values(array_filter($menu, static fn (MenuItem $item): bool => $item->side === MenuItem::RIGHT)),
            'cartCount'    => $cartCount,
            'checkout'     => $checkout,
            'helpUrl'      => $checkout ? self::helpUrl() : null,
            'loggedIn'     => $user !== null,
            'userName'     => $user === null ? null : ($user->email ?? $user->username),
            'canAdmin'     => $isStaff, // staff: the admin link is among accountLinks already, the views do not render it twice
            'accountLinks' => $accountLinks,
            'languages'    => (new LanguageSwitcher())->links(),
        ], ['saveData' => false]);
    }

    /**
     * Whether the matched route is one of the checkout's ("checkout",
     * "checkout-place", … and their localised variants such as "en:checkout"):
     * the purchase has no floating menu button, so nothing leads out of it.
     */
    private static function isCheckout(): bool
    {
        $options = service('router')->getMatchedRouteOptions();
        $name    = is_array($options) && is_string($options['as'] ?? null) ? $options['as'] : '';
        $name    = substr((string) strrchr(':' . $name, ':'), 1); // without a locale prefix

        return $name === 'checkout' || str_starts_with($name, 'checkout-');
    }

    /**
     * Where a customer stuck in the checkout can reach the seller: the phone
     * from Settings › Seller, else the e-mail address; null without either.
     */
    private static function helpUrl(): ?string
    {
        $seller = (new SellerSettings())->all();
        $phone  = PhoneLink::href((string) $seller['phone']);

        if ($phone !== null) {
            return $phone;
        }

        $email = trim((string) $seller['email']);

        return $email === '' ? null : 'mailto:' . $email;
    }

    /**
     * Width and height of a picture; for an SVG, which getimagesize() does
     * not read, from its viewBox (else its width and height attributes).
     *
     * @return array{0?: int, 1?: int}
     */
    private static function imageSize(string $file): array
    {
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'svg') {
            $size = getimagesize($file);

            return $size === false ? [] : [$size[0], $size[1]];
        }

        $head = (string) file_get_contents($file, false, null, 0, 4096);

        if (preg_match('/viewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/', $head, $m) === 1
            || preg_match('/<svg[^>]*\swidth="([\d.]+)(?:px)?"[^>]*\sheight="([\d.]+)(?:px)?"/', $head, $m) === 1) {
            $width  = (int) round((float) $m[1]);
            $height = (int) round((float) $m[2]);

            return $width > 0 && $height > 0 ? [$width, $height] : [];
        }

        return [];
    }
}
