<?php
/**
 * The account layout: the navigation as a sidebar from `md` up. On phones
 * the dashboard lists the sections (_menu), and every section page shows a
 * way back to it. A page deeper than a section (an order, a form) has its
 * own link to its parent instead.
 *
 * @var string $active key of the current page in the account navigation
 */
$navItems = (new IgniterShop\Account\Libraries\Navigation())->items();
$here     = rtrim(current_url(true)->getPath(), '/');
$isTop    = false;

foreach ($navItems as $key => $item) {
    if ($key !== 'dashboard' && rtrim((string) parse_url(url_to($item['route']), PHP_URL_PATH), '/') === $here) {
        $isTop = true;
    }
}
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('main'); ?>
<main class="mx-auto grid max-w-5xl gap-8 px-4 py-10 md:grid-cols-[13rem_1fr] md:gap-12">
    <nav class="hidden md:block" aria-label="<?= esc(lang('Account.nav.label'), 'attr'); ?>">
        <ul class="flex flex-col gap-0.5 rounded-card border-2 border-line bg-surface p-2">
            <?php foreach ($navItems as $key => $item) : ?>
                <li>
                    <a href="<?= esc(url_to($item['route']), 'attr'); ?>"
                        class="block whitespace-nowrap rounded-control px-3 py-2 text-sm transition-colors <?= $key === $active ? 'bg-surface-muted font-bold text-ink' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'; ?>"<?= $key === $active ? ' aria-current="page"' : ''; ?>>
                        <?= esc(lang($item['label'])); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <div class="min-w-0">
        <?php if ($isTop) : ?>
            <p class="mb-4 text-sm md:hidden"><a href="<?= esc(url_to('account'), 'attr'); ?>" class="underline underline-offset-4" data-back-to-account><span aria-hidden="true">←</span> <?= esc(lang('Account.title')); ?></a></p>
        <?php endif; ?>
        <?= $this->renderSection('content'); ?>
    </div>
</main>
<?= $this->endSection(); ?>
