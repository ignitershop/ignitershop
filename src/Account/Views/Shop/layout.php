<?php
/**
 * @var string $active key of the current page in the account navigation
 */
$navItems = [
    'dashboard' => ['route' => 'account', 'label' => 'Account.nav.dashboard'],
    'profile'   => ['route' => 'account-profile', 'label' => 'Account.nav.profile'],
    'addresses' => ['route' => 'account-addresses', 'label' => 'Account.nav.addresses'],
    'orders'    => ['route' => 'account-orders', 'label' => 'Account.nav.orders'],
];

// Entries of other domains (Account::$navigation), before privacy
foreach (config('Account')->navigation as $extra) {
    if (route_to($extra['route']) !== false) {
        $navItems[$extra['key']] = ['route' => $extra['route'], 'label' => $extra['label']];
    }
}

$navItems['privacy'] = ['route' => 'account-privacy', 'label' => 'Account.nav.privacy'];
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('main'); ?>
<main class="mx-auto grid max-w-5xl gap-8 px-4 py-10 md:grid-cols-[13rem_1fr] md:gap-12">
    <nav aria-label="<?= esc(lang('Account.nav.label'), 'attr'); ?>" class="-mx-4 overflow-x-auto px-4 md:mx-0 md:overflow-visible md:px-0">
        <ul class="flex gap-2 md:flex-col md:gap-0.5 md:rounded-card md:border-2 md:border-line md:bg-surface md:p-2">
            <?php foreach ($navItems as $key => $item) : ?>
                <li class="shrink-0">
                    <a href="<?= esc(url_to($item['route']), 'attr'); ?>"
                        class="block whitespace-nowrap rounded-control px-3 py-2 text-sm transition-colors <?= $key === $active ? 'bg-surface-muted font-bold text-ink' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'; ?>"<?= $key === $active ? ' aria-current="page"' : ''; ?>>
                        <?= esc(lang($item['label'])); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <div class="min-w-0">
        <?= $this->renderSection('content'); ?>
    </div>
</main>
<?= $this->endSection(); ?>
