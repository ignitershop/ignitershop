<?php

/**
 * A content page in Settings (home page, about page): one card per section,
 * the fields from the page's ContentSettings::FIELDS. Pictures get an
 * upload (_image_field), `lines` fields are rows (_content_rows).
 *
 * @var string                                                        $lang       language prefix, e.g. Shop.homeAdmin
 * @var string                                                        $action     form URL
 * @var string|null                                                   $previewUrl the page on the storefront
 * @var array<string, string>                                         $form
 * @var array<string, list<list<string>>>                             $rows       rows of the `lines` fields
 * @var array<string, array<string, string>>                          $columns    ContentSettings::COLUMNS
 * @var array<string, string>                                         $errors
 * @var array<string, array<string, array{type: string, max: int}>> $sections
 * @var list<string>                                                  $hideable   sections with a "show on the site" switch
 * @var list<string>                                                  $hidden     sections hidden from the site
 * @var IgniterShop\Shop\Services\SiteImages                        $images
 * @var string|null                                                   $locale       language of a translation form, null: the main form
 * @var array<string, string>                                         $locales      switched-on languages => name, the default first
 * @var string                                                        $formUrl      the form without a language
 * @var list<string>                                                  $translatable fields on this form
 * @var array<string, string>                                         $defaults     the default language's texts, on a translation form
 */
$defaultLocale = array_key_first($locales);
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang($lang . '.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang($lang . '.title'); ?></h2>
                <div class="text-secondary mt-1"><?= lang($lang . '.intro'); ?></div>
            </div>
            <?php if ($previewUrl !== null): ?>
                <div class="col-auto">
                    <a href="<?= esc($previewUrl, 'attr'); ?>" class="btn" target="_blank" rel="noopener"><?= icon('external-link'); ?> <?= lang('Shop.homeAdmin.preview'); ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if (count($locales) > 1): ?>
            <ul class="nav nav-tabs mb-3" data-content-languages>
                <?php foreach ($locales as $code => $name): ?>
                    <?php $current = $code === ($locale ?? $defaultLocale); ?>
                    <li class="nav-item">
                        <a href="<?= esc($code === $defaultLocale ? $formUrl : $formUrl . '?lang=' . rawurlencode($code), 'attr'); ?>" class="nav-link<?= $current ? ' active' : ''; ?>"<?= $current ? ' aria-current="page"' : ''; ?>><?= icon('language'); ?> <?= esc($name); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($locale !== null): ?>
                <div class="alert alert-info" role="status"><?= esc(lang('Shop.admin.translationIntro', [$locales[$locale] ?? $locale, $locales[$defaultLocale] ?? (string) $defaultLocale])); ?></div>
            <?php endif; ?>
        <?php endif; ?>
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
        <form method="post" action="<?= esc($action, 'attr'); ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field(); ?>
            <?php if ($locale !== null): ?>
                <input type="hidden" name="locale" value="<?= esc($locale, 'attr'); ?>">
            <?php endif; ?>
            <div class="row row-cards">
                <?php foreach ($sections as $section => $sectionFields): ?>
                    <?php $fields = array_intersect_key($sectionFields, array_flip($translatable)); ?>
                    <?php if ($fields === []) {
                        continue;
                    } ?>
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title"><?= lang($lang . '.sections.' . $section); ?></h3>
                                    <div class="card-subtitle"><?= lang($lang . '.sectionHints.' . $section); ?></div>
                                </div>
                                <?php if ($locale === null && in_array($section, $hideable, true)): ?>
                                    <div class="card-actions">
                                        <label class="form-check form-switch m-0" data-section-switch="<?= esc($section, 'attr'); ?>">
                                            <input type="hidden" name="visible[<?= esc($section, 'attr'); ?>]" value="0">
                                            <input class="form-check-input" type="checkbox" name="visible[<?= esc($section, 'attr'); ?>]" value="1"<?= in_array($section, $hidden, true) ? '' : ' checked'; ?>>
                                            <span class="form-check-label"><?= lang('Shop.admin.showOnSite'); ?></span>
                                        </label>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <?php foreach ($fields as $field => $spec): ?>
                                    <?php
                                    $id      = 'home-' . $field;
                                    $invalid = isset($errors[$field]) ? ' is-invalid' : '';
                                    $mono    = $spec['type'] === 'url' ? ' font-monospace' : '';
                                    $hintKey = $lang . '.hints.' . $field;
                                    $hint    = lang($hintKey);
                                    $aria        = field_aria($id, $hint !== $hintKey, isset($errors[$field]));
                                    // A translation form shows the default language's text where it has one
                                    $placeholder = ($defaults[$field] ?? '') !== '' && $spec['type'] !== 'lines' ? $defaults[$field] : lang($lang . '.placeholders.' . $field, ['currency' => currency_symbol()]);
                                    ?>
                                    <div class="mb-3">
                                        <?php if ($spec['type'] === 'lines'): ?>
                                            <div class="form-label" id="<?= esc($id, 'attr'); ?>"><?= lang($lang . '.fields.' . $field); ?></div>
                                        <?php else: ?>
                                            <label class="form-label" for="<?= esc($id, 'attr'); ?>"><?= lang($lang . '.fields.' . $field); ?></label>
                                        <?php endif; ?>
                                        <?php if ($spec['type'] === 'image'): ?>
                                            <?= $this->setData([
                                                'id'          => $id,
                                                'name'        => $field,
                                                'upload'      => 'uploads[' . $field . ']',
                                                'value'       => $form[$field] ?? '',
                                                'preview'     => $images->previewUrl($form[$field] ?? ''),
                                                'error'       => $errors[$field] ?? null,
                                                'placeholder' => lang($lang . '.placeholders.' . $field),
                                                'max'         => $spec['max'],
                                                'compact'     => false,
                                                'hasHint'     => $hint !== $hintKey,
                                            ])->include('IgniterShop\Shop\Views\Admin\_image_field'); ?>
                                        <?php elseif ($spec['type'] === 'lines'): ?>
                                            <?= $this->setData([
                                                'field'      => $field,
                                                'fieldRows'  => $rows[$field] ?? [],
                                                'rowColumns' => $columns[$field] ?? [],
                                                'invalid'    => isset($errors[$field]),
                                            ])->include('IgniterShop\Shop\Views\Admin\_content_rows'); ?>
                                        <?php elseif ($spec['type'] === 'textarea'): ?>
                                            <textarea class="form-control<?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>" rows="3" maxlength="<?= $spec['max']; ?>" placeholder="<?= esc($placeholder, 'attr'); ?>"<?= $aria; ?>><?= esc($form[$field] ?? ''); ?></textarea>
                                        <?php else: ?>
                                            <input type="text" class="form-control<?= $invalid . $mono; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>" value="<?= esc($form[$field] ?? '', 'attr'); ?>" maxlength="<?= $spec['max']; ?>" placeholder="<?= esc($placeholder, 'attr'); ?>"<?= $aria; ?><?= $mono !== '' ? ' spellcheck="false"' : ''; ?>>
                                        <?php endif; ?>
                                        <?php if ($hint !== $hintKey): ?>
                                            <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= esc($hint); ?></small>
                                        <?php endif; ?>
                                        <?php if (isset($errors[$field]) && $spec['type'] !== 'image'): ?>
                                            <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($errors[$field]); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Shop.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
