<?php

use IgniterShop\Customers\Entities\CustomerAddress;

/** @var array<string, list<CustomerAddress>> $addresses by type */
?>
<?= $this->extend('IgniterShop\Account\Views\Shop\layout'); ?>

<?= $this->section('title'); ?><?= esc(lang('Account.addresses.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Account.addresses.title')); ?></h1>

<?php foreach ($addresses as $type => $list) : ?>
<section
    class="mt-8"
    data-address-type="<?= esc($type, 'attr'); ?>"
>
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-lg font-semibold"><?= esc(lang('Customers.addressTypes.' . $type)); ?></h2>
        <a
            href="<?= esc(url_to('account-address-new') . '?type=' . $type, 'attr'); ?>"
            class="text-sm underline underline-offset-4"
        >
            <?= esc(lang('Account.addresses.addOfType', [lang('Customers.addressTypes.' . $type)])); ?>
        </a>
    </div>

    <?php if ($list === []) : ?>
    <p class="mt-2 text-sm text-stone-600"><?= esc(lang('Account.addresses.empty')); ?></p>
    <?php else : ?>
    <ul class="mt-3 grid gap-4 sm:grid-cols-2">
        <?php foreach ($list as $address) : ?>
        <li class="rounded-md border border-stone-200 p-4 text-sm">
            <?php if ($address->is_default) : ?>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-600">
                <?= esc(lang('Account.addresses.default')); ?></p>
            <?php endif; ?>
            <address class="not-italic">
                <?= esc($address->name); ?><br>
                <?php if ($address->company !== null) : ?><?= esc($address->company); ?><br><?php endif; ?>
                <?= esc($address->street); ?><br>
                <?= esc($address->zip . ' ' . $address->city); ?><br>
                <?= esc($address->country_code); ?>
                <?php if ($address->phone !== null) : ?><br><?= esc($address->phone); ?><?php endif; ?>
            </address>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <a
                    href="<?= esc(url_to('account-address-edit', $address->id), 'attr'); ?>"
                    class="underline underline-offset-4"
                ><?= esc(lang('Account.addresses.edit')); ?></a>
                <?php if (! $address->is_default) : ?>
                <form
                    action="<?= esc(url_to('account-address-default', $address->id), 'attr'); ?>"
                    method="post"
                >
                    <?= csrf_field(); ?>
                    <button
                        type="submit"
                        class="underline underline-offset-4"
                    ><?= esc(lang('Account.addresses.makeDefault')); ?></button>
                </form>
                <?php endif; ?>
                <form
                    action="<?= esc(url_to('account-address-delete', $address->id), 'attr'); ?>"
                    method="post"
                >
                    <?= csrf_field(); ?>
                    <button
                        type="submit"
                        class="text-red-700 underline underline-offset-4"
                    ><?= esc(lang('Account.addresses.delete')); ?></button>
                </form>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?= $this->endSection(); ?>
