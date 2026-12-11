<?php
/**
 * The account sections as a list of rows, for phones (the sidebar does the
 * job from `md` up). Shown on the dashboard, built from the same entries as
 * the sidebar, so the ones other domains add appear too.
 */
$items   = (new IgniterShop\Account\Libraries\Navigation())->items();
$row     = 'flex min-h-12 w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-surface-muted';
$chevron = '<svg class="size-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6l-6 6"/></svg>';

unset($items['dashboard']);
?>
<nav class="mt-8 md:hidden" aria-label="<?= esc(lang('Account.nav.label'), 'attr'); ?>" data-account-menu>
    <ul class="panel divide-y-2 divide-line overflow-hidden">
        <?php foreach ($items as $item) : ?>
            <li>
                <a href="<?= esc(url_to($item['route']), 'attr'); ?>" class="<?= $row; ?>">
                    <?= icon($item['icon'], 'size-5 shrink-0 text-ink-muted'); ?>
                    <span class="grow font-bold"><?= esc(lang($item['label'])); ?></span>
                    <?= $chevron; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <form method="post" action="<?= esc(url_to('logout'), 'attr'); ?>" class="mt-4">
        <?= csrf_field(); ?>
        <button type="submit" class="btn btn-secondary w-full"><?= icon('logout', 'size-5 shrink-0'); ?><?= esc(lang('Account.nav.logout')); ?></button>
    </form>
</nav>
