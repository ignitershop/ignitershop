<?php
/**
 * The complaint form.
 *
 * @var \IgniterShop\Orders\Entities\Order                         $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem>               $items
 * @var list<\IgniterShop\Returns\Enums\DesiredResolution>         $resolutions
 * @var int                                                    $complaintDays
 */
$oldItem       = (string) old('order_item_id');
$oldResolution = (string) old('desired_resolution');
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.complaint.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <h1 class="text-4xl sm:text-5xl"><?= esc(lang('Returns.complaint.title')); ?></h1>
    <p class="mt-2 text-stone-700"><?= esc(lang('Returns.complaint.forOrder', [$order->number])); ?></p>
    <p class="mt-4 text-sm text-stone-700"><?= esc(lang('Returns.complaint.intro', [$complaintDays])); ?></p>

    <form method="post" action="<?= esc(url_to('complaint-submit', $order->public_id), 'attr'); ?>" enctype="multipart/form-data" class="mt-8 space-y-6">
        <?= csrf_field(); ?>

        <div>
            <label for="complaint-item" class="block text-sm font-medium"><?= esc(lang('Returns.fields.item')); ?> *</label>
            <select id="complaint-item" name="order_item_id" required class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                <?php foreach ($items as $item) : ?>
                    <option value="<?= esc((string) $item->id, 'attr'); ?>"<?= $oldItem === (string) $item->id ? ' selected' : ''; ?>><?= esc($item->name . ($item->variant_label !== null ? ' (' . $item->variant_label . ')' : '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="complaint-description" class="block text-sm font-medium"><?= esc(lang('Returns.fields.description')); ?> *</label>
            <textarea id="complaint-description" name="description" rows="5" minlength="10" maxlength="5000" required placeholder="<?= esc(lang('Returns.placeholders.description'), 'attr'); ?>" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2"><?= esc((string) old('description')); ?></textarea>
            <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.complaint.descriptionHint')); ?></p>
        </div>

        <fieldset>
            <legend class="block text-sm font-medium"><?= esc(lang('Returns.fields.desiredResolution')); ?> *</legend>
            <div class="mt-2 space-y-1">
                <?php foreach ($resolutions as $index => $resolution) : ?>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="radio" name="desired_resolution" value="<?= esc($resolution->value, 'attr'); ?>" required<?= $oldResolution === $resolution->value || ($oldResolution === '' && $index === 0) ? ' checked' : ''; ?>>
                        <?= esc($resolution->label()); ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div>
            <label for="complaint-photo" class="block text-sm font-medium"><?= esc(lang('Returns.fields.photo')); ?></label>
            <input type="file" id="complaint-photo" name="photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block text-sm">
            <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.complaint.photoHint')); ?></p>
        </div>

        <p class="text-sm text-stone-700"><?= esc(lang('Returns.complaint.confirmationTo', [$order->email])); ?></p>

        <button type="submit" class="btn btn-primary"><?= esc(lang('Returns.complaint.submit')); ?></button>
    </form>
</main>
<?= $this->endSection(); ?>
