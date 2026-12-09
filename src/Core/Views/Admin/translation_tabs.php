<?php

/**
 * Translated fields of an admin form in language tabs
 * (public/assets/js/translation-tabs.js), for domains that render their own
 * fields. The Catalog forms use their own partial on the same component.
 *
 * The default locale is always there. Another locale shows up once it has
 * a translation, an error, or the admin adds it ("Add language"); until
 * then its fieldset is disabled, so nothing is submitted for it. With
 * $removable, a tab can be taken away: its fields are emptied and
 * disabled, and the controller treats a locale it does not receive as one
 * without a translation. Without JavaScript every locale is shown and
 * submitted.
 *
 * @var list<string>          $locales   default locale first
 * @var array<string, string> $labels    locale => tab label
 * @var array<string, string> $panes     locale => the fields of that locale, rendered and escaped
 * @var list<string>          $filled    locales that have a translation
 * @var list<string>          $invalid   locales with a validation error
 * @var bool|null             $removable whether a translation can be taken away (default true)
 */
$defaultLocale = $locales[0];
$removable ??= true;
$added  = array_values(array_filter($locales, static fn (string $locale): bool => $locale === $defaultLocale || in_array($locale, $filled, true) || in_array($locale, $invalid, true)));
$active = array_values(array_intersect($added, $invalid))[0] ?? $defaultLocale;
$others = array_values(array_diff($locales, [$defaultLocale]));
?>
<div class="card mb-3 translation-tabs" x-data="translationTabs"
     data-locales="<?= esc(json_encode($locales, JSON_THROW_ON_ERROR), 'attr'); ?>"
     data-added="<?= esc(json_encode($added, JSON_THROW_ON_ERROR), 'attr'); ?>"
     data-active="<?= esc($active, 'attr'); ?>"
     data-remove-confirm="<?= esc(lang('App.translations.removeConfirm'), 'attr'); ?>">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <?php foreach ($locales as $locale): ?>
                <li class="nav-item" role="presentation"<?= $locale === $defaultLocale ? '' : ' x-show="isAdded(\'' . esc($locale, 'attr') . '\')"'; ?>>
                    <a href="#translation-<?= esc($locale, 'attr'); ?>" class="nav-link<?= $locale === $active ? ' active' : ''; ?>" role="tab"
                       x-bind:class="{ active: isActive('<?= esc($locale, 'attr'); ?>') }" x-bind:aria-selected="isActive('<?= esc($locale, 'attr'); ?>')" x-on:click.prevent="show('<?= esc($locale, 'attr'); ?>')">
                        <?= esc($labels[$locale] ?? strtoupper($locale)); ?>
                        <?php if (in_array($locale, $invalid, true)): ?>
                            <span class="badge bg-danger badge-dot ms-2" title="<?= esc(lang('App.translations.hasErrors'), 'attr'); ?>"></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <?php if ($others !== []): ?>
                <li class="nav-item dropdown ms-auto" x-show="canAdd" hidden x-bind:hidden="false">
                    <button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= icon('language'); ?><?= lang('App.translations.add'); ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($others as $locale): ?>
                            <button type="button" class="dropdown-item" x-show="!isAdded('<?= esc($locale, 'attr'); ?>')" x-on:click="add('<?= esc($locale, 'attr'); ?>')">
                                <?= esc($labels[$locale] ?? strtoupper($locale)); ?>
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
            <fieldset id="translation-<?= esc($locale, 'attr'); ?>" class="translation-pane" role="tabpanel" x-show="isActive('<?= esc($locale, 'attr'); ?>')"
                <?= $isDefault ? '' : 'x-bind:disabled="!isAdded(\'' . esc($locale, 'attr') . '\')"'; ?>>
                <?php if (! $isDefault): ?>
                    <div class="d-flex align-items-center mb-3 gap-2">
                        <span class="text-secondary small"><?= lang('App.translations.optional'); ?></span>
                        <?php if ($removable): ?>
                            <button type="button" class="btn btn-ghost-danger btn-sm ms-auto" x-on:click="remove('<?= esc($locale, 'attr'); ?>')" hidden x-bind:hidden="false">
                                <?= icon('trash'); ?><?= lang('App.translations.remove'); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?= $panes[$locale] ?? ''; ?>
            </fieldset>
        <?php endforeach; ?>
    </div>
</div>
