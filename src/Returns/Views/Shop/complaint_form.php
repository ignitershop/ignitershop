<?php
/**
 * The complaint form.
 *
 * @var \IgniterShop\Orders\Entities\Order                         $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem>               $items
 * @var list<\IgniterShop\Returns\Enums\DesiredResolution>         $resolutions
 * @var int                                                    $complaintDays
 * @var int                                                    $photoMaxCount
 * @var array<int, string>                                     $itemImages image URL by order item id
 * @var bool                                                   $owner      the signed-in owner, on the account layout
 * @var string                                                 $orderUrl   the order page
 */
$oldItem       = (string) old('order_item_id');
$oldResolution = (string) old('desired_resolution');
?>
<?= $this->extend($owner ? config('Layouts')->account : config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.complaint.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
    <p class="mb-4 text-sm"><a href="<?= esc($orderUrl, 'attr'); ?>" class="underline underline-offset-4" data-back-to-order><span aria-hidden="true">←</span> <?= esc(lang('Returns.orderLink', [$order->number])); ?></a></p>

    <h1 class="text-3xl sm:text-4xl"><?= esc(lang('Returns.complaint.title')); ?></h1>
    <p class="mt-2 text-stone-700"><?= esc(lang('Returns.complaint.forOrder', [$order->number])); ?></p>
    <p class="mt-4 text-sm text-stone-700"><?= esc(lang('Returns.complaint.intro', [$complaintDays])); ?></p>

    <form method="post" action="<?= esc(url_to('complaint-submit', $order->public_id), 'attr'); ?>" enctype="multipart/form-data" class="mt-8 space-y-4">
        <?= csrf_field(); ?>

        <fieldset class="panel px-5 py-4">
            <legend class="float-left w-full text-sm font-medium"><?= esc(lang('Returns.fields.item')); ?> *</legend>
            <div class="clear-both space-y-2 pt-3">
                <?php foreach ($items as $index => $item) : ?>
                    <label class="choice-card flex items-center gap-3">
                        <input type="radio" name="order_item_id" value="<?= esc((string) $item->id, 'attr'); ?>" class="top-1/2 -translate-y-1/2" required<?= $oldItem === (string) $item->id || ($oldItem === '' && $index === 0) ? ' checked' : ''; ?>>
                        <?php if (isset($itemImages[$item->id])) : ?>
                            <img src="<?= esc($itemImages[$item->id], 'attr'); ?>" alt="" width="64" height="64" loading="lazy" class="size-16 shrink-0 rounded-control object-cover" data-item-image>
                        <?php endif; ?>
                        <span class="min-w-0">
                            <span class="block font-bold"><?= esc($item->name); ?></span>
                            <?php if ($item->variant_label !== null) : ?><span class="block text-xs text-ink-muted"><?= esc($item->variant_label); ?></span><?php endif; ?>
                            <?php if ($item->personalization !== null) : ?><span class="block text-xs text-ink-muted"><?= esc(lang('Orders.fields.personalization')); ?>: <?= esc($item->personalization); ?></span><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="panel px-5 py-4">
            <label for="complaint-description" class="block text-sm font-medium"><?= esc(lang('Returns.fields.description')); ?> *</label>
            <textarea id="complaint-description" name="description" rows="5" minlength="10" maxlength="5000" required placeholder="<?= esc(lang('Returns.placeholders.description'), 'attr'); ?>" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2"><?= esc((string) old('description')); ?></textarea>
            <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.complaint.descriptionHint')); ?></p>
        </div>

        <fieldset class="panel px-5 py-4">
            <legend class="float-left w-full text-sm font-medium"><?= esc(lang('Returns.fields.desiredResolution')); ?> *</legend>
            <div class="clear-both grid gap-3 pt-3 sm:grid-cols-2">
                <?php foreach ($resolutions as $index => $resolution) : ?>
                    <label class="choice-card">
                        <input type="radio" name="desired_resolution" value="<?= esc($resolution->value, 'attr'); ?>" required<?= $oldResolution === $resolution->value || ($oldResolution === '' && $index === 0) ? ' checked' : ''; ?>>
                        <span class="block font-bold"><?= esc($resolution->label()); ?></span>
                        <span class="block text-sm text-ink-muted"><?= esc(lang('Returns.desiredResolutionHint.' . $resolution->value)); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="panel px-5 py-4">
            <label for="complaint-photo" class="block text-sm font-medium"><?= esc(lang('Returns.fields.photos')); ?></label>
            <?php // A plain file input in a dashed drop area: files dropped on it are picked natively, and it works without JS ?>
            <input type="file" id="complaint-photo" name="photo[]" multiple accept="image/jpeg,image/png,image/webp" aria-describedby="complaint-photo-hint"
                class="mt-2 block w-full cursor-pointer rounded-card border-2 border-dashed border-line bg-surface-muted px-4 py-8 text-center text-sm text-ink-muted file:mr-3 file:cursor-pointer file:rounded-control file:border-0 file:bg-accent file:px-3 file:py-1.5 file:text-sm file:font-bold file:text-on-accent hover:border-accent focus-visible:outline-2 focus-visible:outline-offset-2">
            <p class="mt-2 text-sm font-medium"><?= esc(lang('Returns.complaint.photoDrop')); ?></p>
            <p id="complaint-photo-hint" class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.complaint.photoHint', [$photoMaxCount])); ?></p>
        </div>

        <p class="text-sm text-stone-700"><?= esc(lang('Returns.complaint.confirmationTo', [$order->email])); ?></p>

        <button type="submit" class="btn btn-primary"><?= esc(lang('Returns.complaint.submit')); ?></button>
    </form>
<?= $this->endSection(); ?>

<?php if (! $owner) : ?>
<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <?= $this->renderSection('content'); ?>
</main>
<?= $this->endSection(); ?>
<?php endif; ?>
