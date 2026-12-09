<?php
/**
 * Confirmation page after a request of any type (InquiryController::sent()).
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Inquiries.sent.title', [$inquiry->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <div role="status" class="rounded-md bg-green-50 px-4 py-3 text-green-900">
        <p class="font-semibold"><?= esc(lang('Inquiries.sent.title', [$inquiry->number])); ?></p>
        <p class="mt-1 text-sm"><?= esc(lang('Inquiries.sent.body', [$inquiry->email])); ?></p>
    </div>

    <div class="mt-8">
        <?= $this->include('IgniterShop\Inquiries\Views\Shop\_details'); ?>
    </div>

    <p class="mt-8"><a href="<?= esc(site_url('/'), 'attr'); ?>" class="underline underline-offset-4"><?= esc(lang('Inquiries.backToShop')); ?></a></p>
</main>
<?= $this->endSection(); ?>
