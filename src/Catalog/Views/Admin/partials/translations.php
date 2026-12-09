<?php

/**
 * Translated fields in language tabs (public/assets/js/translation-tabs.js).
 *
 * The default locale is always there. Another locale shows up once it has
 * a translation or the admin adds it ("Add language"); until then its
 * fields are disabled, so nothing is submitted for it. Taking a
 * translation away enables a `translations_removed[]` field, and the
 * controller deletes that locale (AdminController::removedLocales()).
 * Without JavaScript every locale is shown and submitted as before.
 *
 * With $seo, meta_title and meta_description go into a "search engines"
 * block with a live search result preview (SeoController).
 *
 * @var list<string>                    $locales default locale first
 * @var array<string, mixed>            $form
 * @var array<string, string>           $errors
 * @var array<string, string>           $fields field => input type (text, textarea)
 * @var array{kind: string}|null        $seo
 * @var array<string, string>           $placeholders field => example text, over Catalog.placeholders.<field>
 * @var list<string>                    $advanced     fields kept in a collapsed "Advanced" section (e.g. slug); it opens when one of them has an error
 */
$defaultLocale = $locales[0];
$seo ??= null;
$advanced ??= [];
$placeholders ??= [];
$placeholder = static function (string $name) use ($placeholders): ?string {
    if (isset($placeholders[$name])) {
        return $placeholders[$name];
    }

    $key = 'Catalog.placeholders.' . $name;

    return lang($key) === $key ? null : lang($key);
};
$seoFields     = $seo === null ? [] : ['meta_title' => 'text', 'meta_description' => 'textarea'];
$plainFields   = array_diff_key($fields, $seoFields);
$basicFields   = array_diff_key($plainFields, array_flip($advanced));
$advancedFields = array_intersect_key($plainFields, array_flip($advanced));
$hasErrorIn    = static fn (string $locale, array $names): bool => array_filter(array_keys($names), static fn (string $name): bool => isset($errors['translations.' . $locale . '.' . $name])) !== [];
$hasValues     = static function (string $locale) use ($form, $fields): bool {
    foreach (array_keys($fields) as $field) {
        if (trim((string) ($form['translations'][$locale][$field] ?? '')) !== '') {
            return true;
        }
    }

    return false;
};
$hasErrors = static function (string $locale) use ($errors): bool {
    foreach (array_keys($errors) as $key) {
        if (str_starts_with($key, 'translations.' . $locale . '.')) {
            return true;
        }
    }

    return false;
};

$added  = array_values(array_filter($locales, static fn (string $locale): bool => $locale === $defaultLocale || $hasValues($locale) || $hasErrors($locale)));
$active = array_values(array_filter($added, $hasErrors))[0] ?? $defaultLocale;
$others = array_values(array_diff($locales, [$defaultLocale]));
$field  = static fn (string $locale, string $name): string => 'translations-' . $locale . '-' . $name;
?>
<div class="card mb-3 translation-tabs" x-data="translationTabs"
     data-locales="<?= esc(json_encode($locales, JSON_THROW_ON_ERROR), 'attr'); ?>"
     data-added="<?= esc(json_encode($added, JSON_THROW_ON_ERROR), 'attr'); ?>"
     data-active="<?= esc($active, 'attr'); ?>"
     data-remove-confirm="<?= esc(lang('Catalog.admin.translations.removeConfirm'), 'attr'); ?>">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <?php foreach ($locales as $locale): ?>
                <li class="nav-item" role="presentation"<?= $locale === $defaultLocale ? '' : ' x-show="isAdded(\'' . $locale . '\')"'; ?>>
                    <a href="#translation-<?= esc($locale, 'attr'); ?>" class="nav-link<?= $locale === $active ? ' active' : ''; ?>" role="tab"
                       x-bind:class="{ active: isActive('<?= $locale; ?>') }" x-bind:aria-selected="isActive('<?= $locale; ?>')" x-on:click.prevent="show('<?= $locale; ?>')">
                        <?= esc(\IgniterShop\Core\Libraries\LanguageNames::name($locale)); ?>
                        <?php if ($hasErrors($locale)): ?>
                            <span class="badge bg-danger badge-dot ms-2" title="<?= esc(lang('Catalog.admin.translations.hasErrors'), 'attr'); ?>"></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <?php if ($others !== []): ?>
                <li class="nav-item dropdown ms-auto" x-show="canAdd" hidden x-bind:hidden="false">
                    <button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= icon('language'); ?><?= lang('Catalog.admin.translations.add'); ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($others as $locale): ?>
                            <button type="button" class="dropdown-item" x-show="!isAdded('<?= $locale; ?>')" x-on:click="add('<?= $locale; ?>')">
                                <?= esc(\IgniterShop\Core\Libraries\LanguageNames::name($locale)); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </li>
            <?php endif; ?>
        </ul>
    </div>
    <div class="card-body">
        <?php foreach ($locales as $locale): ?>
            <?php $isDefault = $locale === $defaultLocale; ?>
            <fieldset id="translation-<?= esc($locale, 'attr'); ?>" class="translation-pane" role="tabpanel" x-show="isActive('<?= $locale; ?>')"
                <?= $isDefault ? '' : 'x-bind:disabled="!isAdded(\'' . $locale . '\')"'; ?>>
                <?php if (! $isDefault): ?>
                    <div class="d-flex align-items-center mb-3 gap-2">
                        <span class="text-secondary small"><?= lang('Catalog.admin.translations.optional'); ?></span>
                        <button type="button" class="btn btn-ghost-danger btn-sm ms-auto" x-on:click="remove('<?= $locale; ?>')" hidden x-bind:hidden="false">
                            <?= icon('trash'); ?><?= lang('Catalog.admin.translations.remove'); ?>
                        </button>
                    </div>
                <?php endif; ?>
                <?php foreach ($basicFields as $name => $type): ?>
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translation_field', [
                        'locale'      => $locale,
                        'name'        => $name,
                        'type'        => $type,
                        'id'          => $field($locale, $name),
                        'value'       => (string) ($form['translations'][$locale][$name] ?? ''),
                        'error'       => $errors['translations.' . $locale . '.' . $name] ?? null,
                        'required'    => $name === 'name' && $isDefault,
                        'placeholder' => $placeholder($name),
                    ], ['saveData' => false]); ?>
                <?php endforeach; ?>
                <?php if ($advancedFields !== []): ?>
                    <details class="form-advanced"<?= $hasErrorIn($locale, $advancedFields) ? ' open' : ''; ?>>
                        <summary><?= lang('Catalog.admin.advanced.title'); ?> <span class="text-secondary small fw-normal"><?= lang('Catalog.admin.advanced.hint'); ?></span></summary>
                        <div class="form-advanced-body">
                            <?php foreach ($advancedFields as $name => $type): ?>
                                <?= view('IgniterShop\Catalog\Views\Admin\partials\translation_field', [
                        'locale'      => $locale,
                        'name'        => $name,
                        'type'        => $type,
                        'id'          => $field($locale, $name),
                        'value'       => (string) ($form['translations'][$locale][$name] ?? ''),
                        'error'       => $errors['translations.' . $locale . '.' . $name] ?? null,
                        'required'    => $name === 'name' && $isDefault,
                        'placeholder' => $placeholder($name),
                    ], ['saveData' => false]); ?>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>
                <?php if ($seo !== null): ?>
                    <details class="form-advanced"<?= $hasErrorIn($locale, $seoFields) ? ' open' : ''; ?>>
                        <summary><?= lang('Catalog.admin.seo.title'); ?> <span class="text-secondary small fw-normal"><?= lang('Catalog.admin.seo.summary'); ?></span></summary>
                        <div class="form-advanced-body">
                        <p class="text-secondary small mb-3"><?= lang('Catalog.admin.seo.hint'); ?></p>
                        <div class="seo-preview mb-3"
                             hx-get="<?= url_to('admin-catalog-seo-preview'); ?>"
                             hx-trigger="load, input changed delay:400ms from:closest fieldset"
                             hx-include="closest fieldset"
                             hx-vals="<?= esc(json_encode(['kind' => $seo['kind'], 'locale' => $locale], JSON_THROW_ON_ERROR), 'attr'); ?>"
                             hx-sync="this:replace"
                             aria-live="polite"></div>
                        <?php foreach ($seoFields as $name => $type): ?>
                            <?= view('IgniterShop\Catalog\Views\Admin\partials\translation_field', [
                                'locale'   => $locale,
                                'name'     => $name,
                                'type'     => $type,
                                'id'       => $field($locale, $name),
                                'value'    => (string) ($form['translations'][$locale][$name] ?? ''),
                                'error'    => $errors['translations.' . $locale . '.' . $name] ?? null,
                                'required' => false,
                                'rows'     => 2,
                            ], ['saveData' => false]); ?>
                        <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>
            </fieldset>
        <?php endforeach; ?>
        <?php foreach ($others as $locale): ?>
            <input type="hidden" name="translations_removed[]" value="<?= esc($locale, 'attr'); ?>" disabled x-bind:disabled="isAdded('<?= $locale; ?>')">
        <?php endforeach; ?>
    </div>
</div>
