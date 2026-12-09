<?php

/**
 * Marketing › Wishlists › Settings.
 *
 * @var array<string, bool|int|string> $form
 * @var array<string, string>          $errors
 */
$maxError = $errors['maxItems'] ?? null;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Wishlist.admin.settings.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-wishlist'); ?>"><?= lang('Wishlist.admin.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Wishlist.admin.settings.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Wishlist.offer.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-wishlist-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-body">
                            <label class="form-check form-switch mb-4">
                                <input class="form-check-input" type="checkbox" name="guestsEnabled" value="1"<?= $form['guestsEnabled'] === true ? ' checked' : ''; ?>>
                                <span class="form-check-label fw-bold"><?= lang('Wishlist.admin.settings.fields.guestsEnabled'); ?></span>
                                <span class="form-check-description"><?= lang('Wishlist.admin.settings.hints.guestsEnabled'); ?></span>
                            </label>
                            <div class="mb-3">
                                <label class="form-label required" for="wishlist-max-items"><?= lang('Wishlist.admin.settings.fields.maxItems'); ?></label>
                                <input type="number" class="form-control w-auto<?= $maxError === null ? '' : ' is-invalid'; ?>" id="wishlist-max-items" name="maxItems"<?= field_aria('wishlist-max-items', true, $maxError !== null); ?>
                                       value="<?= esc((string) $form['maxItems'], 'attr'); ?>" placeholder="<?= esc(lang('Wishlist.admin.settings.placeholders.maxItems'), 'attr'); ?>" min="1" max="1000" required>
                                <small class="form-hint" id="wishlist-max-items-hint"><?= lang('Wishlist.admin.settings.hints.maxItems'); ?></small>
                                <?php if ($maxError !== null): ?>
                                    <div class="invalid-feedback d-block" id="wishlist-max-items-error"><?= esc($maxError); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-body">
                            <h3 class="card-title"><?= lang('Wishlist.admin.settings.legalTitle'); ?></h3>
                            <p class="text-secondary mb-0"><?= lang('Wishlist.admin.settings.legal'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Wishlist.admin.settings.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
