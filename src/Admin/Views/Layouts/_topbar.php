<?php

declare(strict_types=1);

/**
 * The bar above every admin page: the sidebar fold
 * toggle and the command palette (Ctrl+K) on the left, the shop link and the colour mode switch on the right.
 * Folding and the colour mode are Tabler's (tabler-theme.min.js, admin.js).
 */
?>
<header class="navbar navbar-expand d-print-none admin-topbar">
    <div class="container-fluid">
        <button type="button" class="btn btn-action sidebar-toggle d-none d-lg-inline-flex" data-bs-toggle="sidebar-folded" aria-pressed="false"
                aria-label="<?= esc(lang('Admin.nav.fold'), 'attr'); ?>" title="<?= esc(lang('Admin.nav.fold'), 'attr'); ?>">
            <?= icon('layout-sidebar-left-collapse', 'sidebar-toggle-fold') . icon('layout-sidebar-left-expand', 'sidebar-toggle-unfold'); ?>
        </button>
        <?= $this->include('IgniterShop\Admin\Views\Admin\search\_palette'); ?>
        <div class="navbar-nav flex-row ms-auto gap-1">
            <a href="<?= url_to('home'); ?>" class="btn btn-action" aria-label="<?= esc(lang('Admin.nav.shop'), 'attr'); ?>" title="<?= esc(lang('Admin.nav.shop'), 'attr'); ?>">
                <?= icon('building-store'); ?>
            </a>
            <button type="button" class="btn btn-action hide-theme-dark" data-admin-theme="dark"
                    aria-label="<?= esc(lang('Admin.nav.themeDark'), 'attr'); ?>" title="<?= esc(lang('Admin.nav.themeDark'), 'attr'); ?>">
                <?= icon('moon'); ?>
            </button>
            <button type="button" class="btn btn-action hide-theme-light" data-admin-theme="light"
                    aria-label="<?= esc(lang('Admin.nav.themeLight'), 'attr'); ?>" title="<?= esc(lang('Admin.nav.themeLight'), 'attr'); ?>">
                <?= icon('sun'); ?>
            </button>
        </div>
    </div>
</header>
