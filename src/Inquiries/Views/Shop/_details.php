<?php
/**
 * What the customer asked for: shared by the confirmation and quote pages.
 * The rows of the request's type (dimensions, a text to print, …) come
 * between the variant and the quantity.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 */
?>
<dl class="grid gap-2 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-6" data-inquiry-details>
    <dt class="text-stone-600"><?= esc(lang('Inquiries.fields.number')); ?></dt>
    <dd class="font-mono"><?= esc($inquiry->number); ?></dd>
    <?php if ($inquiry->product_name !== null) : ?>
        <dt class="text-stone-600"><?= esc(lang('Inquiries.fields.product')); ?></dt>
        <dd><?= esc($inquiry->product_name); ?></dd>
    <?php endif; ?>
    <?php if ($inquiry->variant_label !== null) : ?>
        <dt class="text-stone-600"><?= esc($inquiry->text('fields.variant')); ?></dt>
        <dd><?= esc($inquiry->variant_label); ?></dd>
    <?php endif; ?>
    <?php foreach ($inquiry->detailRows() as $detail) : ?>
        <dt class="text-stone-600"><?= esc($detail->label); ?></dt>
        <dd class="whitespace-pre-line<?= $detail->prominent ? ' font-medium' : ''; ?>" data-inquiry-detail="<?= esc($detail->key, 'attr'); ?>"><?= esc($detail->value); ?></dd>
    <?php endforeach; ?>
    <dt class="text-stone-600"><?= esc(lang('Inquiries.fields.quantity')); ?></dt>
    <dd><?= esc((string) $inquiry->quantity); ?></dd>
    <?php if ($inquiry->note !== null) : ?>
        <dt class="text-stone-600"><?= esc($inquiry->text('fields.note')); ?></dt>
        <dd class="whitespace-pre-line"><?= esc($inquiry->note); ?></dd>
    <?php endif; ?>
</dl>
