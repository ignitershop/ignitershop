<?php

/**
 * The consent choices, shared by the banner and the settings page. "Accept
 * all" and "Reject optional" are equal buttons; only the categories the
 * configured tools make worth asking about are listed, unticked unless the
 * visitor ticked them before.
 *
 * @var array{analytics: bool, marketing: bool} $current
 * @var array<string, string>                   $offer    category => names of its tools
 * @var string                                  $back     path to return to
 * @var string                                  $idPrefix
 * @var bool                                    $open     show the categories open
 * @var string                                  $intro    banner only: the short text, laid out beside the buttons
 */
$intro ??= '';
$offer ??= []; // an old override of the banner may not pass it: no categories rather than an error
$compact = $intro !== '';
?>
<form method="post" action="<?= esc(url_to('consent-save'), 'attr'); ?>" class="<?= $compact ? 'flex flex-col gap-3 md:flex-row md:items-center md:justify-between md:gap-8' : 'space-y-4'; ?>" data-consent-form>
    <?= csrf_field(); ?>
    <input type="hidden" name="back" value="<?= esc($back, 'attr'); ?>">
    <div class="<?= $compact ? 'min-w-0 md:flex-1' : 'space-y-4'; ?>">
        <?php if ($compact): ?>
            <p class="text-sm"><?= esc($intro); ?>
                <a href="<?= esc(url_to('consent-settings'), 'attr'); ?>" class="link"><?= esc(lang('Consent.banner.more')); ?></a>
            </p>
        <?php endif; ?>
        <?php if ($offer !== []): ?>
            <details class="group<?= $compact ? ' mt-2' : ''; ?>"<?= $open ? ' open' : ''; ?>>
                <summary class="cursor-pointer text-sm font-medium underline underline-offset-4"><?= esc(lang('Consent.banner.customise')); ?></summary>
                <div class="mt-3 space-y-3 text-sm<?= $compact ? '' : ''; ?>">
                    <p class="flex items-start gap-3">
                        <input type="checkbox" checked disabled class="mt-1" id="<?= esc($idPrefix, 'attr'); ?>-necessary">
                        <label for="<?= esc($idPrefix, 'attr'); ?>-necessary"><strong><?= esc(lang('Consent.categories.necessary.title')); ?></strong> · <?= esc(lang('Consent.categories.necessary.description')); ?></label>
                    </p>
                    <?php foreach ($offer as $category => $names): ?>
                        <p class="flex items-start gap-3">
                            <input type="checkbox" name="<?= esc($category, 'attr'); ?>" value="1" class="mt-1" id="<?= esc($idPrefix . '-' . $category, 'attr'); ?>"<?= $current[$category] ? ' checked' : ''; ?>>
                            <label for="<?= esc($idPrefix . '-' . $category, 'attr'); ?>"><strong><?= esc(lang('Consent.categories.' . $category . '.title')); ?></strong> · <?= esc(lang('Consent.categories.' . $category . '.description', [$names])); ?></label>
                        </p>
                    <?php endforeach; ?>
                    <button type="submit" name="choice" value="custom" class="btn btn-secondary btn-sm"><?= esc(lang('Consent.banner.save')); ?></button>
                </div>
            </details>
        <?php endif; ?>
    </div>
    <div class="<?= $compact ? 'grid grid-cols-2 gap-3 md:flex md:shrink-0' : 'flex flex-wrap gap-3'; ?>">
        <button type="submit" name="choice" value="none" class="btn btn-primary"><?= esc(lang('Consent.banner.rejectAll')); ?></button>
        <button type="submit" name="choice" value="all" class="btn btn-primary"><?= esc(lang('Consent.banner.acceptAll')); ?></button>
    </div>
</form>
