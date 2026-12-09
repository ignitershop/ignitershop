<?php

/**
 * One translated field of a language tab (partials/translations).
 *
 * @var string      $locale
 * @var string      $name     field, e.g. name, slug, description
 * @var string      $type     text, textarea or richtext (Markdown with formatting buttons and a preview)
 * @var string      $id
 * @var string      $value
 * @var string|null $error
 * @var bool        $required
 * @var int|null    $rows
 * @var string|null $placeholder
 */
$inputName   = 'translations[' . $locale . '][' . $name . ']';
$placeholder ??= null;
$attributes  = $placeholder === null || $placeholder === '' ? '' : ' placeholder="' . esc($placeholder, 'attr') . '"';
$hint      = match ($name) {
    'slug'             => lang('Catalog.admin.slugHint'),
    'meta_title'       => lang('Catalog.admin.seo.titleHint'),
    'meta_description' => lang('Catalog.admin.seo.descriptionHint'),
    'specs'            => lang('Catalog.admin.specsHint'),
    'badge'            => esc(lang('Catalog.admin.badgeHint')),
    default            => $type === 'richtext' ? lang('Catalog.admin.richText.hint') : null,
};
$attributes .= field_aria($id, $hint !== null, $error !== null);
$buttons = [
    'bold'         => 'bold',
    'italic'       => 'italic',
    'heading'      => 'heading',
    'bulletList'   => 'list',
    'numberedList' => 'list-numbers',
    'link'         => 'link',
];
?>
<div class="mb-3">
    <label class="form-label<?= $required ? ' required' : ''; ?>" for="<?= esc($id, 'attr'); ?>"><?= lang('Catalog.fields.' . $name); ?></label>
    <?php if ($type === 'richtext'): ?>
        <div x-data="markdownEditor"
             data-sample-bold="<?= esc(lang('Catalog.admin.richText.sampleBold'), 'attr'); ?>"
             data-sample-italic="<?= esc(lang('Catalog.admin.richText.sampleItalic'), 'attr'); ?>"
             data-sample-link="<?= esc(lang('Catalog.admin.richText.sampleLink'), 'attr'); ?>">
            <div class="btn-toolbar mb-1 gap-1" role="toolbar" aria-label="<?= esc(lang('Catalog.admin.richText.toolbar'), 'attr'); ?>" aria-controls="<?= esc($id, 'attr'); ?>" hidden x-bind:hidden="false">
                <?php foreach ($buttons as $action => $buttonIcon): ?>
                    <button type="button" class="btn btn-sm btn-ghost-secondary btn-icon" x-on:click="<?= $action; ?>"
                            title="<?= esc(lang('Catalog.admin.richText.' . $action), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.richText.' . $action), 'attr'); ?>"><?= icon($buttonIcon); ?></button>
                <?php endforeach; ?>
            </div>
            <textarea class="form-control font-monospace<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>" rows="<?= (int) ($rows ?? 8); ?>" x-ref="input"<?= $attributes; ?>><?= esc($value); ?></textarea>
        </div>
        <details class="rich-text-preview-box mt-2">
            <summary class="text-secondary small"><?= lang('Catalog.admin.richText.preview'); ?></summary>
            <div class="card card-body mt-2"
                 hx-get="<?= url_to('admin-catalog-rich-text-preview'); ?>"
                 hx-trigger="toggle from:closest details, input changed delay:500ms from:#<?= esc($id, 'attr'); ?>"
                 hx-include="#<?= esc($id, 'attr'); ?>"
                 hx-vals="<?= esc(json_encode(['locale' => $locale, 'field' => $name], JSON_THROW_ON_ERROR), 'attr'); ?>"
                 hx-sync="this:replace"
                 aria-live="polite"></div>
        </details>
    <?php elseif ($type === 'textarea'): ?>
        <textarea class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>" rows="<?= (int) ($rows ?? 4); ?>"<?= $attributes; ?>><?= esc($value); ?></textarea>
    <?php else: ?>
        <input type="text" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>" value="<?= esc($value, 'attr'); ?>"<?= $attributes; ?>>
    <?php endif; ?>
    <?php if ($hint !== null): ?>
        <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= $hint; ?></small>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="invalid-feedback" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
    <?php endif; ?>
</div>
