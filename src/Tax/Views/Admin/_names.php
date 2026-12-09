<?php

/**
 * The name of a tax class, one field per enabled language.
 *
 * @var array<string, string> $errors  keyed names.<locale>
 * @var list<string>          $locales default first
 * @var array<string, string> $names   locale => name
 */
$defaultLocale = $locales[0];
$single        = count($locales) === 1;
?>
<?php foreach ($locales as $locale): ?>
    <?php
    $id    = 'field-name-' . $locale;
    $error = $errors['names.' . $locale] ?? null;
    $label = $single ? lang('Tax.fields.name') : lang('Tax.admin.nameIn', [\IgniterShop\Core\Libraries\LanguageNames::name($locale)]);
    ?>
    <div class="mb-3">
        <label class="form-label<?= $locale === $defaultLocale ? ' required' : ''; ?>" for="<?= esc($id, 'attr'); ?>">
            <?= esc($label); ?>
            <?php if ($locale !== $defaultLocale): ?>
                <span class="form-label-description"><?= lang('Tax.admin.optional'); ?></span>
            <?php endif; ?>
        </label>
        <input type="text" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="names[<?= esc($locale, 'attr'); ?>]"<?= field_aria($id, false, $error !== null); ?> value="<?= esc($names[$locale] ?? '', 'attr'); ?>" maxlength="64"<?= $locale === $defaultLocale ? ' placeholder="' . esc(lang('Tax.admin.placeholders.name'), 'attr') . '"' : ''; ?>>
        <?php if ($error !== null): ?>
            <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
