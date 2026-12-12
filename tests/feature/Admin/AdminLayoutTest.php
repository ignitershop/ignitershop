<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use CodeIgniter\Test\TestResponse;
use IgniterShop\Core\Libraries\PlatformVersion;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * The admin layout: menu by permission and flash messages.
 *
 * @internal
 */
final class AdminLayoutTest extends AdminFeatureTestCase
{
    public function testAdminSeesTheCatalogMenu(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertOK();
        $result->assertSeeLink(lang('Admin.dashboard.title'));
        $result->assertSee(lang('Admin.menu.catalog'));
        $result->assertSeeLink(lang('Catalog.admin.products.title'));
        $result->assertSeeLink(lang('Catalog.admin.categories.title'));
        $result->assertSeeLink(lang('Catalog.admin.options.title'));
    }

    public function testMenuHidesWhatTheUserMayNotOpen(): void
    {
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $result = $this->actingAs($user)->get('admin');

        $result->assertOK();
        $result->assertSeeLink(lang('Admin.dashboard.title'));
        $result->assertDontSee(lang('Admin.menu.catalog'));
        $result->assertDontSee(lang('Catalog.admin.products.title'));
    }

    public function testFlashMessagesAreShown(): void
    {
        $result = $this->actingAs($this->admin())
            ->withSession([
                'message' => 'Prihlásený ako admin',
                'error'   => 'Niečo zlyhalo <b>',
                'errors'  => ['email' => 'Neplatný e-mail'],
            ])
            ->get('admin');

        $result->assertOK();
        $result->assertSeeElement('div[role=alert]');
        $result->assertSee('Prihlásený ako admin');
        $result->assertSee('Niečo zlyhalo');
        $result->assertSee('Neplatný e-mail');
        // Escaped, not markup
        $this->assertStringContainsString('zlyhalo &lt;b&gt;', (string) $result->getBody());
    }

    public function testNoAlertWithoutMessages(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $this->assertSame('', $this->toasts($result));
    }

    public function testAFailedRequestHasATranslatedToastReady(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');
        $body   = (string) $result->response()->getBody();

        // admin-feedback.js clones it into the toasts when an htmx request fails
        $this->assertSame(1, preg_match('#<template id="admin-toast-request-failed">(.*?)</template>#s', $body, $template));
        $this->assertStringContainsString('role="alert"', $template[1]);
        $this->assertStringContainsString(esc(lang('App.admin.requestFailed')), $template[1]);
        $this->assertStringContainsString('admin-feedback.js', $body);
        $this->assertStringContainsString('admin-feedback.css', $body);
    }

    public function testASuccessIsAToastThatHidesItself(): void
    {
        $result = $this->actingAs($this->admin())->withSession(['message' => 'Uložené'])->get('admin');

        $this->assertMatchesRegularExpression('#<div class="toast show border-success" role="status" aria-live="polite" data-autohide="\d+"#', (string) $result->response()->getBody());
        $result->assertSee('Uložené');
        $this->assertStringNotContainsString('role="alert"', $this->toasts($result));
    }

    public function testAnInfoIsAToastThatHidesItself(): void
    {
        $result = $this->actingAs($this->admin())->withSession(['info' => 'Čaká na platbu'])->get('admin');

        $this->assertMatchesRegularExpression('#<div class="toast show border-info" role="status" aria-live="polite" data-autohide="\d+"#', (string) $result->response()->getBody());
        $result->assertSee('Čaká na platbu');
        $this->assertStringNotContainsString('role="alert"', $this->toasts($result));
    }

    public function testEveryToastHasACloseButtonAndAnErrorStaysUntilClosed(): void
    {
        $result = $this->actingAs($this->admin())
            ->withSession(['message' => 'Uložené', 'info' => 'Poznámka', 'error' => 'Zlyhalo'])
            ->get('admin');
        $toasts = $this->toasts($result);

        $this->assertSame(3, substr_count($toasts, 'data-bs-dismiss="toast"'));
        $this->assertSame(3, substr_count($toasts, 'aria-label="' . esc(lang('App.admin.close'), 'attr') . '"'));
        $this->assertSame(1, preg_match('#<div class="toast show border-danger" role="alert" aria-live="assertive" aria-atomic="true">#', $toasts));
        $this->assertSame(2, substr_count($toasts, 'data-autohide='));
        $this->assertStringContainsString('Zlyhalo', $toasts);
    }

    public function testTheToastsSitInTheTopCornerAndNotInTheBottomOne(): void
    {
        $result = $this->actingAs($this->admin())->withSession(['message' => 'Uložené'])->get('admin');
        $body   = (string) $result->response()->getBody();

        $this->assertMatchesRegularExpression('#<div class="toast-container admin-toasts position-fixed end-0 p-3" id="admin-toasts">#', $body);
        $this->assertStringNotContainsString('bottom-0', $this->toastContainerTag($body));
    }

    public function testAnHtmxAnswerAddsAnInfoToastToTheContainer(): void
    {
        $html = view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'info', 'message' => 'Hotovo']);

        $this->assertStringContainsString('hx-swap-oob="beforeend:#admin-toasts"', $html);
        $this->assertMatchesRegularExpression('#<div class="toast show border-info" role="status" aria-live="polite" data-autohide="\d+"#', $html);
        $this->assertStringContainsString('data-bs-dismiss="toast"', $html);

        $error = view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'danger', 'message' => 'Zlyhalo']);
        $this->assertStringContainsString('role="alert"', $error);
        $this->assertStringNotContainsString('data-autohide', $error);
    }

    public function testAFormShowingItsOwnErrorsGetsNoErrorToast(): void
    {
        // The staff form marks the invalid field itself
        $result = $this->actingAs($this->userInGroup('superadmin'))
            ->withSession(['errors' => ['email' => 'Neplatný e-mail']])
            ->get('admin/staff/new');

        $result->assertOK();
        $this->assertSame(1, substr_count((string) $result->response()->getBody(), 'Neplatný e-mail'));
        $this->assertSame('', $this->toasts($result));
    }

    public function testTheConfirmDialogDefaultsToADangerDialog(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');
        $body   = (string) $result->response()->getBody();

        // admin.js swaps tone and label from data-confirm-tone / data-confirm-label
        $this->assertStringContainsString('<div class="modal-status bg-danger" data-confirm-status></div>', $body);
        $this->assertStringContainsString('class="btn btn-danger w-100" data-confirm-accept data-default-label="' . esc(lang('App.admin.confirm'), 'attr') . '"', $body);
        $this->assertStringContainsString('data-confirm-icon="primary"', $body);
    }

    public function testErrorsOnAPageWithoutAFormBecomeAToast(): void
    {
        $result = $this->actingAs($this->admin())->withSession(['errors' => ['csv_file' => 'Chýba súbor']])->get('admin');

        $this->assertMatchesRegularExpression('#class="toast show border-danger".*?Chýba súbor#s', (string) $result->response()->getBody());

        // A form page that showed its errors does not hide the next page's toast
        $this->actingAs($this->userInGroup('superadmin'))->withSession(['errors' => ['email' => 'Neplatný e-mail']])->get('admin/staff/new');
        $result = $this->actingAs($this->admin())->withSession(['errors' => ['csv_file' => 'Chýba súbor']])->get('admin');
        $this->assertMatchesRegularExpression('#class="toast show border-danger".*?Chýba súbor#s', (string) $result->response()->getBody());
    }

    public function testTheSidebarGroupsTheModulesInSections(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin');
        $body   = (string) $result->response()->getBody();

        // The sidebar follows the colour mode of the page (light or dark)
        $this->assertSame(1, preg_match('#<aside [^>]*>#', $body, $aside));
        $this->assertStringNotContainsString('data-bs-theme', $aside[0]);

        // Sections in the configured order, each with the entries of its domains
        $titles = [];
        preg_match_all('#<li class="nav-section-title">([^<]+)</li>#', $body, $titles);
        $this->assertSame(
            array_map(lang(...), ['Admin.menu.sales', 'Admin.menu.catalog', 'Admin.menu.marketing', 'Admin.menu.content', 'Admin.menu.settings']),
            $titles[1],
        );

        $labels = [];
        preg_match_all('#<span class="nav-link-title">([^<]+)</span>#', $body, $labels);
        $this->assertSame([
            lang('Admin.dashboard.title'),
            lang('Orders.admin.nav'), lang('Orders.shipments.title'), lang('Customers.admin.nav'), lang('Inquiries.admin.nav'), lang('Returns.admin.withdrawals'), lang('Returns.admin.complaints'), lang('Invoices.admin.title'),
            lang('Catalog.admin.products.title'), lang('Catalog.stock.title'), lang('Catalog.admin.categories.title'), lang('Catalog.admin.options.title'),
            lang('Discounts.admin.nav'), lang('Feeds.admin.nav'), lang('Reviews.admin.menu'), lang('Wishlist.admin.menu'), lang('Cart.reminder.admin.menu'), lang('Consent.admin.menu'),
            lang('Pages.admin.nav'), lang('Shop.homeAdmin.menu'), lang('Shop.aboutAdmin.menu'), lang('Shop.menuAdmin.menu'),
            lang('Shipping.admin.nav'), lang('Payments.admin.nav'), lang('Tax.admin.nav'), lang('Shop.admin.menu'), lang('Settings.menu'), lang('Mail.menu'), lang('Languages.menu'), lang('Users.staff.nav'), lang('Audit.nav'),
        ], $labels[1]);

        // Every entry has its icon
        $this->assertSame(31, substr_count($body, '<span class="nav-link-icon"><svg class="icon"'));
    }

    public function testTheTopBarHoldsTheFoldAndThemeSwitches(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $body = (string) $result->response()->getBody();

        // Everything after the opening of the top bar, and the sidebar alone
        $topBar  = substr($body, (int) strpos($body, '<header class="navbar navbar-expand d-print-none admin-topbar">'));
        $sidebar = substr($body, (int) strpos($body, '<aside'), (int) strpos($body, '</aside>') - (int) strpos($body, '<aside'));

        $this->assertStringContainsString('data-bs-toggle="sidebar-folded"', $topBar);
        $this->assertStringContainsString('data-admin-theme="dark"', $topBar);
        $this->assertStringContainsString('data-admin-theme="light"', $topBar);
        $this->assertStringContainsString('aria-label="' . esc(lang('Admin.nav.shop'), 'attr') . '"', $topBar);
        $this->assertStringNotContainsString('data-admin-theme', $sidebar);
        $this->assertStringNotContainsString('sidebar-folded', $sidebar);
    }

    public function testTheLongestMatchMarksTheCurrentEntry(): void
    {
        $result = $this->actingAs($this->userInGroup('superadmin'))->get('admin/orders/shipments');

        $result->assertOK();
        $body = (string) $result->response()->getBody();

        // Shipments live under admin/orders, but only their own entry is active
        $this->assertSame(1, substr_count($body, 'aria-current="page"'));
        $this->assertSame(1, preg_match('#<li class="nav-item active">\s*<a [^>]*aria-current="page"[^>]*>.*?<span class="nav-link-title">([^<]+)</span>#s', $body, $active));
        $this->assertSame(lang('Orders.shipments.title'), $active[1]);
    }

    public function testTheUserMenuSitsInTheSidebarFooter(): void
    {
        $admin  = $this->admin();
        $result = $this->actingAs($admin)->get('admin');

        $result->assertSee((string) $admin->username, '.navbar-footer');
        $result->assertSee(lang('App.admin.logout'), 'button');
        $result->assertSeeLink(lang('Admin.nav.shop'));
    }

    public function testTheFooterShowsThePlatformVersion(): void
    {
        $result = $this->actingAs($this->admin())->get('admin');

        $result->assertSee(lang('Admin.version', [PlatformVersion::installed()->label()]), 'footer');
    }

    public function testTheStorefrontAndItsHeadersDoNotShowTheVersion(): void
    {
        $result = $this->get('/');
        $label  = lang('Admin.version', [PlatformVersion::installed()->label()]);

        $result->assertOK();
        $this->assertStringNotContainsString($label, (string) $result->response()->getBody());

        foreach ($result->response()->headers() as $name => $header) {
            $line = is_array($header) ? implode(', ', array_map(static fn ($h): string => $h->getValueLine(), $header)) : $header->getValueLine();
            $this->assertStringNotContainsString('IgniterShop', $line, $name);
        }
    }

    public function testWithoutAnOwnBrandTheSidebarShowsTheIgniterShopLogo(): void
    {
        setting('Shop.name', 'Corner Shop Ltd');
        setting('Shop.logo', 'assets/brand/logo.png');

        $result = $this->actingAs($this->admin())->get('admin');
        $body   = (string) $result->response()->getBody();

        // The lockup for light and dark grounds, each hidden in the other colour mode
        $this->assertStringContainsString('class="admin-brand admin-brand-platform"', $body);
        $result->assertDontSeeElement('.admin-brand-name');

        foreach (['lockup-light' => 'hide-theme-dark', 'lockup-dark' => 'hide-theme-light', 'mark-light' => 'hide-theme-dark', 'mark-dark' => 'hide-theme-light'] as $file => $hidden) {
            $this->assertMatchesRegularExpression('#<img src="[^"]*ignitershop-' . $file . '\.svg"[^>]*class="[^"]*' . $hidden . '"#', $body);
        }
        $this->assertStringContainsString('alt="' . lang('Admin.platform') . '"', $body);
        // The storefront logo is made for the dark header band, not the sidebar
        $this->assertStringNotContainsString('assets&#x2F;brand&#x2F;logo.png', $body);
        $this->assertStringNotContainsString('assets/brand/logo.png', $body);

        // The browser title still names the shop
        $result->assertSee(lang('Admin.dashboard.title') . ' · Corner Shop Ltd', 'title');
        // The gray base turns Tabler's neutrals into the brand's ink scale
        $this->assertStringContainsString('data-bs-theme-base="gray"', $body);
    }

    public function testAnOwnNameOrLogoReplacesTheIgniterShopLogo(): void
    {
        setting('Admin.name', 'Dielna');

        $result = $this->actingAs($this->admin())->get('admin');
        $result->assertSee('Dielna', '.admin-brand-name');
        $this->assertStringNotContainsString('admin-brand-platform', (string) $result->response()->getBody());
        $result->assertSee(lang('Admin.dashboard.title') . ' · Dielna', 'title');

        setting('Admin.logo', 'assets/images/logo.svg');

        $result = $this->actingAs($this->admin())->get('admin');
        $this->assertStringContainsString('alt="Dielna" class="admin-brand-logo"', (string) $result->response()->getBody());
        $result->assertDontSeeElement('.admin-brand-name');
        $this->assertStringContainsString('src="' . esc(base_url('assets/images/logo.svg'), 'attr') . '"', (string) $result->response()->getBody());
    }

    public function testALogoForTheDarkThemeIsSwappedWithTheMainOne(): void
    {
        setting('Admin.logo', 'assets/images/logo.svg');
        setting('Admin.logoDark', 'assets/images/logo-dark.svg');

        $body = (string) $this->actingAs($this->admin())->get('admin')->response()->getBody();

        $this->assertStringContainsString('class="admin-brand-logo hide-theme-dark"', $body);
        $this->assertStringContainsString('class="admin-brand-logo hide-theme-light"', $body);
        $this->assertMatchesRegularExpression('/logo\.svg"[^>]*hide-theme-dark/', $body);
        $this->assertMatchesRegularExpression('/logo-dark\.svg"[^>]*hide-theme-light/', $body);
    }

    public function testTheDarkLogoNeedsAMainLogoAndKeepsTodaysMarkupWithout(): void
    {
        setting('Admin.name', 'Dielna');
        setting('Admin.logoDark', 'assets/images/logo-dark.svg');

        $body = (string) $this->actingAs($this->admin())->get('admin')->response()->getBody();
        $this->assertStringNotContainsString('logo-dark.svg', $body);

        setting('Admin.logo', 'assets/images/logo.svg');
        setting('Admin.logoDark', '');

        $body = (string) $this->actingAs($this->admin())->get('admin')->response()->getBody();
        $this->assertStringContainsString('alt="Dielna" class="admin-brand-logo"', $body);
        $this->assertStringNotContainsString('hide-theme', substr($body, (int) strpos($body, 'admin-brand-logo'), 120));
    }

    public function testThePrimaryColourIsAStylesheetFromTheSettings(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/theme.css');

        $result->assertOK();
        $this->assertStringStartsWith('text/css', $result->response()->getHeaderLine('Content-Type'));
        // The IgniterShop electric blue with white text, blue light for links in the dark theme
        $this->assertStringContainsString('--tblr-primary:#2e5bff;', (string) $result->response()->getBody());
        $this->assertStringContainsString('--tblr-primary-fg:var(--tblr-white);', (string) $result->response()->getBody());
        $this->assertStringContainsString('--admin-link-dark:#8ea8ff;', (string) $result->response()->getBody());

        // A light colour gets dark text
        setting('Admin.primaryColor', '#D4A574');

        $result = $this->actingAs($this->admin())->get('admin/theme.css');
        $css    = (string) $result->response()->getBody();
        $this->assertStringContainsString('--tblr-primary:#d4a574;', $css);
        $this->assertStringContainsString('--tblr-primary-rgb:212,165,116;', $css);
        $this->assertStringContainsString('--tblr-primary-fg:var(--tblr-dark);', $css);
        $this->assertStringContainsString('--admin-link-dark:color-mix(in oklab,var(--tblr-white) 40%,#d4a574);', $css);

        // The layout links it with the colour's version, so a change is picked up
        $page = $this->actingAs($this->admin())->get('admin');
        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="[^"]*admin(?:&\#x2F;|/)theme\.css(?:&\#x3F;|\?)v(?:&\#x3D;|=)[0-9a-f]{8}">#', (string) $page->response()->getBody());

        // Not a colour: the default, never the raw value
        setting('Admin.primaryColor', 'red;}body{display:none');

        $css = (string) $this->actingAs($this->admin())->get('admin/theme.css')->response()->getBody();
        $this->assertStringContainsString('--tblr-primary:#2e5bff;', $css);
        $this->assertStringNotContainsString('display', $css);
    }

    public function testTheThemeCssNeedsAnAdmin(): void
    {
        $this->get('admin/theme.css')->assertRedirect();
    }

    private function toastContainerTag(string $body): string
    {
        $this->assertSame(1, preg_match('#<div class="toast-container[^>]*>#', $body, $tag));

        return $tag[0];
    }

    /**
     * What the toast container holds, without the template next to it.
     */
    private function toasts(TestResponse $result): string
    {
        $this->assertSame(1, preg_match('#<div class="toast-container[^"]*" id="admin-toasts">(.*?)</div>\s*<template#s', (string) $result->response()->getBody(), $toasts));

        return trim($toasts[1]);
    }
}
