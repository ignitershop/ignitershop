<?php
/**
 * Confirmation page after a complaint.
 *
 * @var \IgniterShop\Orders\Entities\Order      $order
 * @var \IgniterShop\Returns\Entities\Complaint $complaint
 * @var bool   $owner    the signed-in owner, on the account layout
 * @var string $orderUrl the order page
 */
?>
<?= $this->extend($owner ? config('Layouts')->account : config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.complaint.sentTitle', [$complaint->number])); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
    <div role="status" class="rounded-md bg-green-50 px-4 py-3 text-green-900">
        <p class="font-semibold"><?= esc(lang('Returns.complaint.sentTitle', [$complaint->number])); ?></p>
        <p class="mt-1 text-sm"><?= esc(lang('Returns.complaint.sentBody', [$complaint->email, $complaint->due_at->toLocalizedString(lang('App.formats.date'))])); ?></p>
    </div>

    <dl class="mt-8 grid gap-2 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-6" data-complaint-details>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.number')); ?></dt>
        <dd class="font-mono"><?= esc($complaint->number); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.order')); ?></dt>
        <dd class="font-mono"><?= esc($order->number); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.submittedAt')); ?></dt>
        <dd><?= esc($complaint->submitted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.item')); ?></dt>
        <dd><?= esc($complaint->item_name . ($complaint->variant_label !== null ? ' (' . $complaint->variant_label . ')' : '')); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.description')); ?></dt>
        <dd class="whitespace-pre-line"><?= esc($complaint->description); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.desiredResolution')); ?></dt>
        <dd><?= esc($complaint->desiredResolution()->label()); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.dueAt')); ?></dt>
        <dd><?= esc($complaint->due_at->toLocalizedString(lang('App.formats.date'))); ?></dd>
    </dl>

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
