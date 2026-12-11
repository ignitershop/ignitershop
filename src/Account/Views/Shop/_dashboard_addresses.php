<?php
/**
 * The default addresses on the account dashboard.
 *
 * @var array<string, IgniterShop\Customers\Entities\CustomerAddress> $addresses by type
 */
?>
<section class="panel px-5 py-4 sm:col-span-2" data-dashboard-addresses>
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="eyebrow"><?= esc(lang('Account.addresses.title')); ?></h2>
        <a href="<?= esc(url_to('account-addresses'), 'attr'); ?>" class="text-sm underline underline-offset-4"><?= esc(lang('Account.dashboard.manageAddresses')); ?></a>
    </div>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <?php foreach ($addresses as $type => $address) : ?>
        <div data-address-type="<?= esc($type, 'attr'); ?>">
            <p class="text-xs font-bold"><?= esc(lang('Customers.addressTypes.' . $type)); ?></p>
            <address class="mt-1 text-sm not-italic leading-relaxed">
                <?= esc($address->name); ?><br>
                <?php if ($address->company !== null) : ?><?= esc($address->company); ?><br><?php endif; ?>
                <?= esc($address->street); ?><br>
                <?= esc($address->zip . ' ' . $address->city); ?>, <?= esc($address->country_code); ?>
            </address>
        </div>
        <?php endforeach; ?>
    </div>
</section>
