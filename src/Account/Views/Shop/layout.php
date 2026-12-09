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
<main class="mx-auto grid max-w-5xl gap-8 px-4 py-10 md:grid-cols-[12rem_1fr]">
    <nav aria-label="<?= esc(lang('Account.nav.label'), 'attr'); ?>">
        <ul class="flex flex-wrap gap-x-4 gap-y-2 text-sm md:flex-col">
            <?php foreach ($navItems as $key => $item) : ?>
                <li>
                    <a href="<?= esc(url_to($item['route']), 'attr'); ?>"
                        class="underline-offset-4 hover:underline<?= $key === $active ? ' font-semibold' : ''; ?>"<?= $key === $active ? ' aria-current="page"' : ''; ?>>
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
