<?php
/**
 * Order number and e-mail: when they match an order, the link to the
 * withdrawal or complaint form is e-mailed to the order's address.
 *
 * @var string $kind withdrawal | complaint
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.' . $kind . '.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-xl px-6 py-12">
    <h1 class="text-4xl sm:text-5xl"><?= esc(lang('Returns.' . $kind . '.title')); ?></h1>
    <p class="mt-4 text-stone-700"><?= esc(lang('Returns.' . $kind . '.lookupIntro')); ?></p>

    <form method="post" action="<?= esc(url_to($kind . '-find'), 'attr'); ?>" class="mt-8 space-y-4" data-returns-lookup>
        <?= csrf_field(); ?>
        <div>
            <label for="returns-number" class="block text-sm font-medium"><?= esc(lang('Returns.fields.orderNumber')); ?> *</label>
            <input type="text" id="returns-number" name="number" inputmode="numeric" maxlength="12" required value="<?= esc((string) old('number'), 'attr'); ?>"
                placeholder="<?= esc(lang('Returns.placeholders.orderNumber'), 'attr'); ?>"
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
        </div>
        <div>
            <label for="returns-email" class="block text-sm font-medium"><?= esc(lang('Returns.fields.email')); ?> *</label>
            <input type="email" id="returns-email" name="email" maxlength="255" required autocomplete="email" value="<?= esc((string) old('email'), 'attr'); ?>"
                placeholder="<?= esc(lang('Returns.placeholders.email'), 'attr'); ?>"
                class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.lookupEmailHint')); ?></p>
        </div>
        <button type="submit" class="btn btn-primary"><?= esc(lang('Returns.lookupSubmit')); ?></button>
    </form>
</main>
<?= $this->endSection(); ?>
