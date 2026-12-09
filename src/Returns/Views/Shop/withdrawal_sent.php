<?php
/**
 * Confirmation page after a withdrawal.
 *
 * @var \IgniterShop\Orders\Entities\Order        $order
 * @var \IgniterShop\Returns\Entities\Withdrawal  $withdrawal
 * @var string|null                           $iban       masked
 * @var int                                   $goodsReturnDays
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.withdrawal.sentTitle')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <div role="status" class="rounded-md bg-green-50 px-4 py-3 text-green-900">
        <p class="font-semibold"><?= esc(lang('Returns.withdrawal.sentTitle')); ?></p>
        <p class="mt-1 text-sm"><?= esc(lang('Returns.withdrawal.sentBody', [$withdrawal->email, $goodsReturnDays])); ?></p>
    </div>

    <h1 class="mt-8 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Returns.withdrawal.forOrder', [$order->number])); ?></h1>
    <?= $this->include('IgniterShop\Returns\Views\Shop\_withdrawal_details'); ?>

    <p class="mt-8"><a href="<?= esc(site_url('/'), 'attr'); ?>" class="underline underline-offset-4"><?= esc(lang('Returns.backToShop')); ?></a></p>
</main>
<?= $this->endSection(); ?>
