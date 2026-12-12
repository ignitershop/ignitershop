<?php

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Config\AdminMenu;
use IgniterShop\Admin\Config\AdminSearch;
use IgniterShop\Admin\Libraries\AdminBrand;
use IgniterShop\Admin\Libraries\AdminMenuBuilder;
use IgniterShop\Admin\Services\AdminSearchService;
use IgniterShop\Core\Libraries\PlatformVersion;

$bundle = new \IgniterShop\Core\Bundles\AdminBundle();
$brand  = new AdminBrand();
$user   = auth()->user();

// The sidebar: entries registered by the domains (AdminMenu config), only
// those the user may open; url_is() marks the current one.
$menu = (new AdminMenuBuilder(config(AdminMenu::class)))->build($user, url_is(...));

// Quick actions of the command palette (Ctrl+K): the same entries plus the
// AdminSearch actions the user may open.
$palette = $user instanceof User ? (new AdminSearchService(config(AdminSearch::class)))->quickActions($menu, $user->can(...)) : [];

// Flash messages become toasts. Validation errors stay with a form that
// shows them itself (an error summary or invalid fields): such a view ends
// with $this->setVar('showsErrors', …), so nothing appears twice.
$main   = $this->renderSection('main');
$errors = session('errors');
$errors = ($showsErrors ?? false) === true ? [] : (is_array($errors) ? array_values($errors) : [$errors]);
$toasts = [
    'success' => array_filter([session('message')], is_string(...)),
    'info'    => array_filter([session('info')], is_string(...)),
    'danger'  => array_filter([session('error'), ...$errors], is_string(...)),
];
?>
<!doctype html>
<html lang="<?= esc(service('request')->getLocale()); ?>" data-bs-theme-base="gray">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <?= (new \IgniterShop\Core\Libraries\Favicon())->tags(); ?>
    <?php // The CSP blocks the <style> htmx injects and eval ?>
    <meta name="htmx-config" content='{"includeIndicatorStyles":false,"allowEval":false,"allowScriptTags":false,"historyCacheSize":0,"refreshOnHistoryMiss":true,"attributesToSettle":["class","width","height"]}'>
    <title><?= esc($this->renderSection('title')); ?> · <?= esc($brand->name()); ?></title>
    <?= $bundle->head(); ?>
    <link rel="stylesheet" href="<?= esc(url_to('admin-theme-css') . '?v=' . $brand->version(), 'attr'); ?>">
</head>
<body hx-boost="true">
<div class="page">
    <?php // showsErrors is reset, so it does not carry over to the next page the shared renderer draws ?>
    <?= $this->setData(['showsErrors' => false, 'adminMenu' => $menu, 'adminBrand' => $brand, 'adminUser' => $user, 'adminToasts' => $toasts, 'adminPalette' => $palette])->include('IgniterShop\Admin\Views\Layouts\_sidebar'); ?>
    <div class="page-wrapper">
        <?= $this->include('IgniterShop\Admin\Views\Layouts\_topbar'); ?>
        <?= $main; ?>
        <?php // The platform version, for support and upgrades; never shown on the storefront ?>
        <footer class="footer footer-transparent d-print-none">
            <div class="container-xl">
                <span class="text-secondary small" title="<?= esc(lang('Admin.versionTitle'), 'attr'); ?>"><?= esc(lang('Admin.version', [PlatformVersion::installed()->label()])); ?></span>
            </div>
        </footer>
    </div>
</div>
<?= $this->include('IgniterShop\Admin\Views\Layouts\_toasts'); ?>
<?= $this->include('IgniterShop\Admin\Views\Layouts\_confirm'); ?>
<?= $bundle->body(); ?>
<?= $this->include('IgniterShop\Core\Views\Layouts\_lightbox'); ?>
</body>
</html>
