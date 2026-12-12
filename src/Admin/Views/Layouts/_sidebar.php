<?php

/**
 * The admin sidebar (Tabler vertical navbar): brand,
 * grouped menu and the user menu at the bottom. The fold toggle and the
 * colour mode switch are in the top bar (_topbar.php).
 *
 * @var list<array{title: string|null, items: list<array{label: string, url: string, icon: string, active: bool}>}> $adminMenu
 * @var \IgniterShop\Admin\Libraries\AdminBrand                                                                          $adminBrand
 * @var \CodeIgniter\Shield\Entities\User|null                                                                       $adminUser
 */
$logo     = $adminBrand->logoUrl();
$logoDark = $adminBrand->logoDarkUrl();
$email    = (string) ($adminUser?->email ?? '');
$userName = (string) ($adminUser?->username ?? '');
$userName = $userName !== '' ? $userName : $email;
$initials = mb_strtoupper(mb_substr($userName, 0, 1));
?>
<aside class="navbar navbar-vertical navbar-expand-lg d-print-none" aria-label="<?= esc(lang('Admin.nav.label'), 'attr'); ?>">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="<?= esc(lang('Admin.nav.toggle'), 'attr'); ?>">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="navbar-brand">
            <?php if ($adminBrand->isDefault()): ?>
                <?php // The IgniterShop logo: the light or dark file for the colour mode, the mark alone in the folded sidebar ?>
                <a href="<?= url_to('admin-dashboard'); ?>" class="admin-brand admin-brand-platform" aria-label="<?= esc(lang('Admin.platform'), 'attr'); ?>">
                    <img src="<?= esc($adminBrand->platformLogoUrl('mark', 'light'), 'attr'); ?>" alt="" width="32" height="32" class="admin-brand-mark hide-theme-dark">
                    <img src="<?= esc($adminBrand->platformLogoUrl('mark', 'dark'), 'attr'); ?>" alt="" width="32" height="32" class="admin-brand-mark hide-theme-light">
                    <img src="<?= esc($adminBrand->platformLogoUrl('lockup', 'light'), 'attr'); ?>" alt="<?= esc(lang('Admin.platform'), 'attr'); ?>" width="128" height="28" class="admin-brand-logo admin-brand-lockup hide-theme-dark">
                    <img src="<?= esc($adminBrand->platformLogoUrl('lockup', 'dark'), 'attr'); ?>" alt="<?= esc(lang('Admin.platform'), 'attr'); ?>" width="128" height="28" class="admin-brand-logo admin-brand-lockup hide-theme-light">
                </a>
            <?php else: ?>
                <a href="<?= url_to('admin-dashboard'); ?>" class="admin-brand" aria-label="<?= esc($adminBrand->name(), 'attr'); ?>">
                    <span class="avatar avatar-sm bg-primary text-primary-fg admin-brand-mark" aria-hidden="true"><?= esc($adminBrand->initial()); ?></span>
                    <?php if ($logo !== null && $logoDark !== null): ?>
                        <?php // A logo for each colour mode, swapped by Tabler's hide-theme classes ?>
                        <img src="<?= esc($logo, 'attr'); ?>" alt="<?= esc($adminBrand->name(), 'attr'); ?>" class="admin-brand-logo hide-theme-dark">
                        <img src="<?= esc($logoDark, 'attr'); ?>" alt="<?= esc($adminBrand->name(), 'attr'); ?>" class="admin-brand-logo hide-theme-light">
                    <?php elseif ($logo !== null): ?>
                        <img src="<?= esc($logo, 'attr'); ?>" alt="<?= esc($adminBrand->name(), 'attr'); ?>" class="admin-brand-logo">
                    <?php else: ?>
                        <span class="admin-brand-name"><?= esc($adminBrand->name()); ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
        </div>
        <?php if ($adminUser !== null): ?>
            <div class="navbar-footer">
                <ul class="navbar-nav">
                    <li class="nav-item dropup">
                        <a href="#" class="nav-link" data-bs-toggle="dropdown" role="button" aria-expanded="false" aria-label="<?= esc(lang('Admin.nav.userMenu'), 'attr'); ?>">
                            <span class="avatar avatar-sm" aria-hidden="true"><?= esc($initials); ?></span>
                            <span class="nav-link-title ms-2 text-truncate">
                                <?= esc($userName); ?>
                                <?php if ($email !== '' && $email !== $userName): ?>
                                    <span class="d-block small text-secondary text-truncate"><?= esc($email); ?></span>
                                <?php endif; ?>
                            </span>
                        </a>
                        <div class="dropdown-menu">
                            <div class="dropdown-header sidebar-user-header text-truncate"><?= esc($userName); ?></div>
                            <a href="<?= url_to('admin-profile'); ?>" class="dropdown-item"><?= icon('user-circle', 'dropdown-item-icon'); ?><?= lang('Admin.nav.profile'); ?></a>
                            <a href="<?= url_to('home'); ?>" class="dropdown-item"><?= icon('building-store', 'dropdown-item-icon'); ?><?= lang('Admin.nav.shop'); ?></a>
                            <div class="dropdown-divider"></div>
                            <form method="post" action="<?= esc(url_to('logout'), 'attr'); ?>" class="m-0">
                                <?= csrf_field(); ?>
                                <button type="submit" class="dropdown-item"><?= icon('logout', 'dropdown-item-icon'); ?><?= lang('App.admin.logout'); ?></button>
                            </form>
                        </div>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
        <nav class="collapse navbar-collapse" id="sidebar-menu" aria-label="<?= esc(lang('Admin.nav.label'), 'attr'); ?>">
            <ul class="navbar-nav">
                <?php foreach ($adminMenu as $index => $section): ?>
                    <?php if ($section['title'] !== null): ?>
                        <li class="nav-section-title"><?= esc($section['title']); ?></li>
                    <?php elseif ($index > 0): ?>
                        <li class="nav-section-divider" role="separator"></li>
                    <?php endif; ?>
                    <?php foreach ($section['items'] as $item): ?>
                        <li class="nav-item<?= $item['active'] ? ' active' : ''; ?>">
                            <a class="nav-link" href="<?= esc($item['url'], 'attr'); ?>"<?= $item['active'] ? ' aria-current="page"' : ''; ?>
                               data-bs-toggle="tooltip" data-bs-placement="right" data-bs-custom-class="sidebar-tooltip" title="<?= esc($item['label'], 'attr'); ?>">
                                <span class="nav-link-icon"><?= icon($item['icon']); ?></span>
                                <span class="nav-link-title"><?= esc($item['label']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>
</aside>
