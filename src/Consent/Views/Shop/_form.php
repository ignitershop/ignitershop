<?php

/**
 * The consent choices, shared by the banner and the settings page. "Accept
 * all" and "Reject all" are equal buttons; the optional categories start
 * unticked unless the visitor ticked them before.
 *
 * @var array{analytics: bool, marketing: bool} $current
 * @var string                                  $back    path to return to
 * @var string                                  $idPrefix
 * @var bool                                    $open    show the categories open
 */
?>
<form method="post" action="<?= esc(url_to('consent-save'), 'attr'); ?>" class="space-y-4" data-consent-form>
    <?= csrf_field(); ?>
    <input type="hidden" name="back" value="<?= esc($back, 'attr'); ?>">
    <details class="group"<?= $open ? ' open' : ''; ?>>
        <summary class="cursor-pointer text-sm font-medium underline underline-offset-4"><?= esc(lang('Consent.banner.customise')); ?></summary>
        <div class="mt-3 space-y-3 text-sm">
            <p class="flex items-start gap-3">
                <input type="checkbox" checked disabled class="mt-1" id="<?= esc($idPrefix, 'attr'); ?>-necessary">
                <label for="<?= esc($idPrefix, 'attr'); ?>-necessary"><strong><?= esc(lang('Consent.categories.necessary.title')); ?></strong> · <?= esc(lang('Consent.categories.necessary.description')); ?></label>
            </p>
            <?php foreach (['analytics', 'marketing'] as $category): ?>
                <p class="flex items-start gap-3">
                    <input type="checkbox" name="<?= $category; ?>" value="1" class="mt-1" id="<?= esc($idPrefix . '-' . $category, 'attr'); ?>"<?= $current[$category] ? ' checked' : ''; ?>>
                    <label for="<?= esc($idPrefix . '-' . $category, 'attr'); ?>"><strong><?= esc(lang('Consent.categories.' . $category . '.title')); ?></strong> · <?= esc(lang('Consent.categories.' . $category . '.description')); ?></label>
                </p>
            <?php endforeach; ?>
            <button type="submit" name="choice" value="custom" class="btn btn-secondary btn-sm"><?= esc(lang('Consent.banner.save')); ?></button>
        </div>
    </details>
    <div class="flex flex-wrap gap-3">
        <button type="submit" name="choice" value="none" class="btn btn-primary"><?= esc(lang('Consent.banner.rejectAll')); ?></button>
        <button type="submit" name="choice" value="all" class="btn btn-primary"><?= esc(lang('Consent.banner.acceptAll')); ?></button>
    </div>
</form>
