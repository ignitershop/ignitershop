<?php

/**
 * Settings › Shop.
 *
 * @var array<string, string> $form
 * @var array<string, string>                   $errors
 * @var IgniterShop\Shop\Services\SiteImages $images
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Shop.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
        <h2 class="page-title"><?= lang('Shop.admin.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Shop.admin.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Shop.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-shop-settings-update'); ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label required" for="shop-name"><?= lang('Shop.admin.fields.name'); ?></label>
                                <input type="text" class="form-control<?= isset($errors['name']) ? ' is-invalid' : ''; ?>" id="shop-name" name="name"<?= field_aria('shop-name', true, isset($errors['name'])); ?> value="<?= esc($form['name'], 'attr'); ?>" placeholder="<?= esc(lang('Shop.admin.placeholders.name'), 'attr'); ?>" maxlength="100" required>
                                <small class="form-hint" id="shop-name-hint"><?= lang('Shop.admin.hints.name'); ?></small>
                                <?php if (isset($errors['name'])): ?>
                                    <div class="invalid-feedback d-block" id="shop-name-error"><?= esc($errors['name']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="shop-home-title"><?= lang('Shop.admin.fields.homeTitle'); ?></label>
                                <input type="text" class="form-control<?= isset($errors['homeTitle']) ? ' is-invalid' : ''; ?>" id="shop-home-title" name="homeTitle"<?= field_aria('shop-home-title', true, isset($errors['homeTitle'])); ?> value="<?= esc($form['homeTitle'] ?? '', 'attr'); ?>" placeholder="<?= esc(lang('Shop.admin.placeholders.homeTitle'), 'attr'); ?>" maxlength="120">
                                <small class="form-hint" id="shop-home-title-hint"><?= lang('Shop.admin.hints.homeTitle'); ?></small>
                                <?php if (isset($errors['homeTitle'])): ?>
                                    <div class="invalid-feedback d-block" id="shop-home-title-error"><?= esc($errors['homeTitle']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-0">
                                <label class="form-label" for="shop-description"><?= lang('Shop.admin.fields.description'); ?></label>
                                <textarea class="form-control<?= isset($errors['description']) ? ' is-invalid' : ''; ?>" id="shop-description" name="description"<?= field_aria('shop-description', true, isset($errors['description'])); ?> rows="3" maxlength="300" placeholder="<?= esc(lang('Shop.admin.placeholders.description'), 'attr'); ?>"><?= esc($form['description']); ?></textarea>
                                <small class="form-hint" id="shop-description-hint"><?= lang('Shop.admin.hints.description'); ?></small>
                                <?php if (isset($errors['description'])): ?>
                                    <div class="invalid-feedback d-block" id="shop-description-error"><?= esc($errors['description']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-0 mt-3">
                                <label class="form-label" for="shop-delivery-note"><?= lang('Shop.admin.fields.deliveryNote'); ?></label>
                                <textarea class="form-control<?= isset($errors['deliveryNote']) ? ' is-invalid' : ''; ?>" id="shop-delivery-note" name="deliveryNote"<?= field_aria('shop-delivery-note', true, isset($errors['deliveryNote'])); ?> rows="2" maxlength="300" placeholder="<?= esc(lang('Shop.admin.placeholders.deliveryNote', ['currency' => currency_symbol()]), 'attr'); ?>"><?= esc($form['deliveryNote'] ?? ''); ?></textarea>
                                <small class="form-hint" id="shop-delivery-note-hint"><?= lang('Shop.admin.hints.deliveryNote'); ?></small>
                                <?php if (isset($errors['deliveryNote'])): ?>
                                    <div class="invalid-feedback d-block" id="shop-delivery-note-error"><?= esc($errors['deliveryNote']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="mb-0 mt-3">
                                <label class="form-label" for="shop-return-days"><?= lang('Shop.admin.fields.returnDays'); ?></label>
                                <input type="number" class="form-control<?= isset($errors['returnDays']) ? ' is-invalid' : ''; ?>" id="shop-return-days" name="returnDays"<?= field_aria('shop-return-days', true, isset($errors['returnDays'])); ?> value="<?= esc($form['returnDays'] ?? '', 'attr'); ?>" placeholder="14" min="1" max="365" step="1">
                                <small class="form-hint" id="shop-return-days-hint"><?= lang('Shop.admin.hints.returnDays'); ?></small>
                                <?php if (isset($errors['returnDays'])): ?>
                                    <div class="invalid-feedback d-block" id="shop-return-days-error"><?= esc($errors['returnDays']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h3 class="card-title"><?= lang('Shop.admin.logos'); ?></h3>
                                <div class="card-subtitle"><?= lang('Shop.admin.logosHint'); ?></div>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php
                            $pictureFields = ['logo' => 'shop-logo', 'shareImage' => 'shop-share-image', 'adminLogo' => 'shop-admin-logo', 'adminLogoDark' => 'shop-admin-logo-dark'];
                            $lastPicture   = array_key_last($pictureFields);
                            ?>
                            <?php foreach ($pictureFields as $field => $id): ?>
                                <div class="<?= $field === $lastPicture ? 'mb-0' : 'mb-4'; ?>">
                                    <label class="form-label" for="<?= $id; ?>"><?= lang('Shop.admin.fields.' . $field); ?></label>
                                    <?= $this->setData([
                                        'id'          => $id,
                                        'name'        => $field,
                                        'upload'      => 'uploads[' . $field . ']',
                                        'value'       => $form[$field] ?? '',
                                        'preview'     => $images->previewUrl($form[$field] ?? ''),
                                        'error'       => $errors[$field] ?? null,
                                        'placeholder' => lang('Shop.admin.placeholders.logo'),
                                        'max'         => 255,
                                        'compact'     => false,
                                        'hasHint'     => true,
                                    ])->include('IgniterShop\Shop\Views\Admin\_image_field'); ?>
                                    <small class="form-hint" id="<?= $id; ?>-hint"><?= lang('Shop.admin.hints.' . $field); ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Shop.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
