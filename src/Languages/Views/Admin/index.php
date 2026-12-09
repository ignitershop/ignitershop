<?php

/**
 * @var string                                                              $default
 * @var list<string>                                                        $available
 * @var list<string>                                                        $enabled
 * @var array<string, list<IgniterShop\Languages\Data\MissingTranslations>>     $coverage locale => missing
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Languages.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
        <h2 class="page-title"><?= lang('Languages.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Languages.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-5">
                <form method="post" action="<?= url_to('admin-languages-update'); ?>" class="card">
                    <?= csrf_field(); ?>
                    <div class="card-header"><h3 class="card-title"><?= lang('Languages.shopLanguages'); ?></h3></div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($available as $locale): ?>
                            <?php $isDefault = $locale === $default; ?>
                            <label class="list-group-item d-flex align-items-center gap-3">
                                <span class="avatar avatar-sm text-uppercase"><?= esc($locale); ?></span>
                                <span class="flex-fill">
                                    <span class="d-block fw-medium"><?= esc(\IgniterShop\Core\Libraries\LanguageNames::name($locale)); ?></span>
                                    <span class="text-secondary small"><?= $isDefault ? lang('Languages.default') : lang('Languages.additional'); ?></span>
                                </span>
                                <span class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" name="locales[]" value="<?= esc($locale, 'attr'); ?>"
                                        <?= in_array($locale, $enabled, true) ? 'checked' : ''; ?><?= $isDefault ? ' disabled' : ''; ?>
                                           aria-label="<?= esc(lang('Languages.enable', [\IgniterShop\Core\Libraries\LanguageNames::name($locale)]), 'attr'); ?>">
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="card-footer d-flex align-items-center">
                        <small class="text-secondary me-3"><?= lang('Languages.availableHint'); ?></small>
                        <button type="submit" class="btn btn-primary ms-auto"><?= lang('Languages.save'); ?></button>
                    </div>
                </form>
            </div>
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><?= lang('Languages.coverage'); ?></h3></div>
                    <?php if ($coverage === []): ?>
                        <div class="empty">
                            <div class="empty-icon"><?= icon('language'); ?></div>
                            <p class="empty-title"><?= lang('Languages.onlyDefault'); ?></p>
                            <p class="empty-subtitle text-secondary"><?= lang('Languages.onlyDefaultHint'); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="card-body">
                            <?php foreach ($coverage as $locale => $missing): ?>
                                <h4 class="mb-2"><?= esc(\IgniterShop\Core\Libraries\LanguageNames::name($locale)); ?></h4>
                                <?php if ($missing === []): ?>
                                    <p class="text-success d-flex align-items-center gap-2"><?= icon('circle-check'); ?><?= lang('Languages.complete'); ?></p>
                                <?php else: ?>
                                    <div class="list-group mb-4">
                                        <?php foreach ($missing as $item): ?>
                                            <?php $done = $item->total - $item->count; ?>
                                            <div class="list-group-item">
                                                <div class="d-flex align-items-center gap-2 mb-1">
                                                    <span class="fw-medium"><?= esc($item->label); ?></span>
                                                    <span class="text-secondary small ms-auto"><?= lang('Languages.translatedOf', [$done, $item->total]); ?></span>
                                                    <?php if ($item->url !== null): ?>
                                                        <a href="<?= esc($item->url, 'attr'); ?>" class="btn btn-sm"><?= lang('Languages.fill'); ?></a>
                                                    <?php endif; ?>
                                                </div>
                                                <progress class="progress progress-sm language-progress" value="<?= $done; ?>" max="<?= $item->total; ?>"><?= $done; ?> / <?= $item->total; ?></progress>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
