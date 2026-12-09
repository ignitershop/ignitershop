<?php

/**
 * The visitor's consent for consent.js, and the banner while there is no
 * valid choice (Cells\Consent::body()).
 *
 * @var array{decided: bool, analytics: bool, marketing: bool, ga: list<string>, ads: string|null, meta: string|null} $state
 * @var bool   $showBanner
 * @var string $back
 */
?>
<div id="consent-state" hidden data-consent="<?= esc(json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 'attr'); ?>"></div>
<?php if ($showBanner): ?>
    <section class="fixed inset-x-0 bottom-0 z-50 border-t border-control bg-canvas shadow-2xl" role="region" aria-labelledby="consent-title" data-consent-banner>
        <div class="container-shop max-w-3xl py-5">
            <h2 id="consent-title" class="font-display text-lg font-semibold"><?= esc(lang('Consent.banner.title')); ?></h2>
            <p class="mt-2 text-sm"><?= esc(lang('Consent.banner.text')); ?>
                <a href="<?= esc(url_to('consent-settings'), 'attr'); ?>" class="link"><?= esc(lang('Consent.banner.more')); ?></a>
            </p>
            <div class="mt-4">
                <?= view('IgniterShop\Consent\Views\Shop\_form', ['current' => ['analytics' => false, 'marketing' => false], 'back' => $back, 'idPrefix' => 'consent-banner', 'open' => false], ['saveData' => false]); ?>
            </div>
        </div>
    </section>
<?php endif; ?>
