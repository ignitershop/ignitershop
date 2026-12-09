<?php

/**
 * A search result as a search engine would show it, the length of the
 * texts against their limits, and the suggestions with a button to take
 * them over (translationTabs.useSuggestion in public/assets/js/translation-tabs.js).
 *
 * @var string                                             $locale
 * @var string                                             $title
 * @var string                                             $description
 * @var string                                             $host
 * @var string                                             $slug
 * @var IgniterShop\Catalog\Data\MetaSuggestion       $suggestion
 * @var string                                             $ownTitle
 * @var string                                             $ownDescription
 * @var int                                                $titleLength
 * @var int                                                $descriptionLength
 */
$length = static fn (string $text, int $limit): string => mb_strlen($text) . ' / ' . $limit;
$state  = static fn (string $text, int $limit): string => mb_strlen($text) > $limit ? 'text-danger' : 'text-secondary';
?>
<?php // The suggestions become the placeholders of their fields (translation-tabs.js) ?>
<span hidden data-seo-suggestions data-locale="<?= esc($locale, 'attr'); ?>" data-title="<?= esc($suggestion->title, 'attr'); ?>"
      data-description="<?= esc($suggestion->description, 'attr'); ?>" data-slug="<?= esc($slug, 'attr'); ?>"></span>
<div class="seo-result" aria-label="<?= esc(lang('Catalog.admin.seo.preview'), 'attr'); ?>">
    <div class="seo-result-url text-secondary small text-truncate"><?= esc($host); ?><?= $slug === '' ? '' : ' › ' . esc($slug); ?></div>
    <div class="seo-result-title text-truncate"><?= esc($title === '' ? lang('Catalog.admin.seo.noTitle') : $title); ?></div>
    <div class="seo-result-description small text-secondary"><?= esc($description); ?></div>
</div>
<dl class="seo-facts small mb-0">
    <dt><?= lang('Catalog.fields.meta_title'); ?></dt>
    <dd>
        <span class="<?= $state($title, $titleLength); ?>"><?= $length($title, $titleLength); ?></span>
        <?php if ($ownTitle === ''): ?>
            · <?= lang('Catalog.admin.seo.automatic'); ?>
        <?php elseif ($ownTitle !== $suggestion->title && $suggestion->title !== ''): ?>
            · <button type="button" class="btn btn-link btn-sm p-0 align-baseline" x-on:click="useSuggestion($event)"
                      data-field="translations-<?= esc($locale, 'attr'); ?>-meta_title" data-value="<?= esc($suggestion->title, 'attr'); ?>"><?= lang('Catalog.admin.seo.useSuggestion'); ?></button>
            <span class="text-secondary">„<?= esc($suggestion->title); ?>“</span>
        <?php endif; ?>
    </dd>
    <dt><?= lang('Catalog.fields.meta_description'); ?></dt>
    <dd class="mb-0">
        <span class="<?= $state($description, $descriptionLength); ?>"><?= $length($description, $descriptionLength); ?></span>
        <?php if ($ownDescription === ''): ?>
            · <?= lang('Catalog.admin.seo.automatic'); ?>
        <?php elseif ($ownDescription !== $suggestion->description && $suggestion->description !== ''): ?>
            · <button type="button" class="btn btn-link btn-sm p-0 align-baseline" x-on:click="useSuggestion($event)"
                      data-field="translations-<?= esc($locale, 'attr'); ?>-meta_description" data-value="<?= esc($suggestion->description, 'attr'); ?>"><?= lang('Catalog.admin.seo.useSuggestion'); ?></button>
        <?php endif; ?>
    </dd>
</dl>
