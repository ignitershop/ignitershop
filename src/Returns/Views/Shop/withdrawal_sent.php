<?php
/**
 * Confirmation page after a withdrawal.
 *
 * @var \IgniterShop\Orders\Entities\Order        $order
 * @var \IgniterShop\Returns\Entities\Withdrawal  $withdrawal
 * @var string|null                           $iban       masked
 * @var int                                   $goodsReturnDays
 * @var bool   $owner    the signed-in owner, on the account layout
 * @var string $orderUrl the order page
 */
?>
<?= $this->extend($owner ? config('Layouts')->account : config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.withdrawal.sentTitle')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
    <div role="status" class="rounded-md bg-green-50 px-4 py-3 text-green-900">
        <p class="font-semibold"><?= esc(lang('Returns.withdrawal.sentTitle')); ?></p>
        <p class="mt-1 text-sm"><?= esc(lang('Returns.withdrawal.sentBody', [$withdrawal->email, $goodsReturnDays])); ?></p>
    </div>

    <h1 class="mt-8 text-3xl sm:text-4xl tracking-tight"><?= esc(lang('Returns.withdrawal.forOrder', [$order->number])); ?></h1>
    <?= $this->include('IgniterShop\Returns\Views\Shop\_withdrawal_details'); ?>

    <p class="mt-8 flex flex-wrap gap-4">
        <a href="<?= esc($orderUrl, 'attr'); ?>" class="btn btn-primary" data-back-to-order><?= esc(lang('Returns.backToOrder')); ?></a>
        <a href="<?= esc(site_url('/'), 'attr'); ?>" class="btn btn-secondary"><?= esc(lang('Returns.backToShop')); ?></a>
    </p>
<?= $this->endSection(); ?>

<?php if (! $owner) : ?>
<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <?= $this->renderSection('content'); ?>
</main>
<?= $this->endSection(); ?>
<?php endif; ?>
