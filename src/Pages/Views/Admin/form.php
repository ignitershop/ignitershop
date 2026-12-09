<?php

use IgniterShop\Pages\Entities\Page;
use IgniterShop\Pages\ViewModels\PageVersion;

/**
 * @var Page|null             $page
 * @var string                $title
 * @var array<string, mixed>  $form
 * @var array<string, string> $errors
 * @var list<string>          $locales
 * @var string                $action
 * @var string|null           $viewUrl  storefront URL of a published page
 * @var list<PageVersion>     $versions newest first, one entry per locale
 */
$defaultLocale  = $locales[0];
$basicFields    = ['title' => 'text', 'body' => 'textarea'];
$advancedFields = ['slug' => 'text', 'meta_title' => 'text', 'meta_description' => 'text'];
$codeError      = $errors['code'] ?? null;
$positionError  = $errors['position'] ?? null;

// One translated field of a language tab
$input = static function (string $locale, string $field, string $type) use ($form, $errors, $defaultLocale): string {
    $id      = 'translations-' . $locale . '-' . $field;
    $name    = 'translations[' . $locale . '][' . $field . ']';
    $value   = (string) ($form['translations'][$locale][$field] ?? '');
    $error   = $errors['translations.' . $locale . '.' . $field] ?? null;
    $invalid = $error === null ? '' : ' is-invalid';
    $example = esc(lang('Pages.placeholders.' . $field), 'attr');
    $hint    = match ($field) {
        'body'  => lang('Pages.admin.bodyHint'),
        'slug'  => lang('Pages.admin.slugHint'),
        default => null,
    };
    $aria = field_aria($id, $hint !== null, $error !== null);

    return '<div class="mb-3">'
        . '<label class="form-label' . ($field === 'title' && $locale === $defaultLocale ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc(lang('Pages.fields.' . $field)) . '</label>'
        . ($type === 'textarea'
            ? '<textarea class="form-control' . $invalid . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . $aria . ' rows="16" placeholder="' . $example . '">' . esc($value) . '</textarea>'
            : '<input type="text" class="form-control' . $invalid . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . $aria . ' value="' . esc($value, 'attr') . '" placeholder="' . $example . '">')
        . ($hint === null ? '' : '<small class="form-hint" id="' . esc($id . '-hint', 'attr') . '">' . esc($hint) . '</small>')
        . ($error === null ? '' : '<div class="invalid-feedback d-block" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>')
        . '</div>';
};

// Title and text first; the URL and the search engine texts are generated
// when empty, so they wait in a collapsed part that opens on an error
$pane = static function (string $locale) use ($input, $basicFields, $advancedFields, $errors): string {
    $html = '';

    foreach ($basicFields as $field => $type) {
        $html .= $input($locale, $field, $type);
    }

    $open = array_filter(array_keys($advancedFields), static fn (string $field): bool => isset($errors['translations.' . $locale . '.' . $field])) !== [];
    $html .= '<details class="form-advanced mb-0"' . ($open ? ' open' : '') . '>'
        . '<summary>' . esc(lang('App.form.advanced')) . ' <span class="text-secondary small fw-normal">' . esc(lang('App.form.advancedHint')) . '</span></summary>'
        . '<div class="form-advanced-body">';

    foreach ($advancedFields as $field => $type) {
        $html .= $input($locale, $field, $type);
    }

    return $html . '</div></details>';
};

$filled = array_values(array_filter($locales, static function (string $locale) use ($form, $basicFields, $advancedFields): bool {
    foreach (array_keys($basicFields + $advancedFields) as $field) {
        $value = $form['translations'][$locale][$field] ?? '';

        if (is_scalar($value) && trim((string) $value) !== '') {
            return true;
        }
    }

    return false;
}));
$invalid = array_values(array_filter($locales, static fn (string $locale): bool => array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'translations.' . $locale . '.')) !== []));
$isDraft = $page === null || ! $page->is_published;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-pages'); ?>"><?= lang('Pages.admin.title'); ?></a></div>
                <h2 class="page-title">
                    <?= esc($title); ?>
                    <?php if ($page !== null): ?>
                        <?php if ($page->is_published): ?>
                            <span class="badge bg-green-lt ms-2"><?= lang('Pages.admin.isPublished'); ?></span>
                        <?php else: ?>
                            <span class="badge bg-secondary-lt ms-2"><?= lang('Pages.admin.isDraft'); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </h2>
            </div>
            <?php if ($page !== null): ?>
                <div class="col-auto ms-auto d-flex gap-2">
                    <?php if ($viewUrl !== null): ?>
                        <a href="<?= esc($viewUrl, 'attr'); ?>" class="btn" target="_blank" rel="noopener"><?= lang('Pages.admin.view'); ?></a>
                    <?php endif; ?>
                    <?php if ($page->is_published): ?>
                        <form method="post" action="<?= url_to('admin-page-unpublish', $page->id); ?>"
                              hx-confirm="<?= esc(lang('Pages.admin.unpublishConfirm'), 'attr'); ?>" data-confirm-label="<?= esc(lang('Pages.admin.unpublish'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="btn btn-outline-warning"><?= lang('Pages.admin.unpublish'); ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($page->isDeletable()): ?>
                        <form method="post" action="<?= url_to('admin-page-delete', $page->id); ?>"
                              hx-boost="true" hx-confirm="<?= esc(lang('Pages.admin.deleteConfirm'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="btn btn-outline-danger"><?= lang('Pages.admin.delete'); ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Pages.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if ($page !== null && $page->is_published): ?>
            <div class="alert alert-info"><?= lang('Pages.admin.publishedHint'); ?></div>
        <?php endif; ?>
        <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-8">
                    <?php // A locale that is not sent keeps its texts (PageService), so a tab cannot be removed ?>
                    <?= view('IgniterShop\Core\Views\Admin\translation_tabs', [
                        'locales'   => $locales,
                        'labels'    => array_combine($locales, array_map(static fn (string $locale): string => \IgniterShop\Core\Libraries\LanguageNames::name($locale), $locales)),
                        'panes'     => array_combine($locales, array_map($pane, $locales)),
                        'filled'    => $filled,
                        'invalid'   => $invalid,
                        'removable' => false,
                    ], ['saveData' => false]); ?>
                </div>
                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-body">
                            <input type="hidden" name="show_in_footer" value="0">
                            <label class="form-check form-switch mb-3">
                                <input type="checkbox" class="form-check-input" id="field-show_in_footer" name="show_in_footer" value="1"<?= (string) ($form['show_in_footer'] ?? '0') === '1' ? ' checked' : ''; ?>>
                                <span class="form-check-label"><?= lang('Pages.fields.show_in_footer'); ?></span>
                            </label>
                            <details class="form-advanced mb-0"<?= $codeError !== null || $positionError !== null ? ' open' : ''; ?>>
                                <summary><?= lang('App.form.advanced'); ?> <span class="text-secondary small fw-normal"><?= lang('App.form.advancedHint'); ?></span></summary>
                                <div class="form-advanced-body">
                                    <div class="mb-3">
                                        <label class="form-label" for="field-code"><?= lang('Pages.fields.code'); ?></label>
                                        <?php if ($page === null): ?>
                                            <input type="text" class="form-control<?= $codeError === null ? '' : ' is-invalid'; ?>" id="field-code" name="code"<?= field_aria('field-code', true, $codeError !== null); ?> value="<?= esc((string) ($form['code'] ?? ''), 'attr'); ?>" placeholder="<?= esc(lang('Pages.placeholders.code'), 'attr'); ?>">
                                            <small class="form-hint" id="field-code-hint"><?= lang('Pages.admin.codeHint'); ?></small>
                                        <?php else: ?>
                                            <div id="field-code"><?= $page->code === null ? '—' : '<code>' . esc($page->code) . '</code>'; ?></div>
                                        <?php endif; ?>
                                        <?php if ($codeError !== null): ?>
                                            <div class="invalid-feedback d-block" id="field-code-error"><?= esc($codeError); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="field-position"><?= lang('Pages.fields.position'); ?></label>
                                        <input type="number" class="form-control<?= $positionError === null ? '' : ' is-invalid'; ?>" id="field-position" name="position"<?= field_aria('field-position', false, $positionError !== null); ?> value="<?= esc((string) ($form['position'] ?? '0'), 'attr'); ?>" placeholder="<?= esc(lang('Pages.placeholders.position'), 'attr'); ?>">
                                        <?php if ($positionError !== null): ?>
                                            <div class="invalid-feedback d-block" id="field-position-error"><?= esc($positionError); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                    <?php if ($page !== null): ?>
                        <div class="card mb-3">
                            <div class="card-header">
                                <h3 class="card-title"><?= lang('Pages.admin.versions'); ?></h3>
                            </div>
                            <?php if ($versions === []): ?>
                                <div class="card-body text-secondary"><?= lang('Pages.admin.noVersions'); ?></div>
                            <?php else: ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach ($versions as $entry): ?>
                                        <a href="<?= url_to('admin-page-version', $page->id, $entry->version); ?>#locale-<?= esc($entry->locale, 'attr'); ?>" class="list-group-item list-group-item-action">
                                            <strong><?= lang('Pages.admin.versionNumber', [$entry->version]); ?></strong>
                                            <span class="badge bg-secondary-lt ms-1"><?= esc(strtoupper($entry->locale)); ?></span>
                                            <span class="text-secondary small ms-1"><?= esc($entry->publishedAt->toLocalizedString(lang('App.formats.dateTime'))); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Pages.admin.save'); ?></button>
                <?php if ($isDraft): ?>
                    <button type="submit" class="btn" formaction="<?= $page === null ? url_to('admin-page-create-publish') : url_to('admin-page-update-publish', $page->id); ?>"><?= lang('Pages.admin.saveAndPublish'); ?></button>
                <?php endif; ?>
                <a href="<?= url_to('admin-pages'); ?>" class="btn btn-link"><?= lang('Pages.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
