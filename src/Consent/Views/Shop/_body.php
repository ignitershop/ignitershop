<?php

/**
 * The visitor's consent for consent.js, and the banner while there is no
 * valid choice (Cells\Consent::body()).
 *
 * @var array{decided: bool, analytics: bool, marketing: bool, ga: list<string>, ads: string|null, meta: string|null} $state
 * @var array<string, string> $offer  category => names of its tools
 * @var string $intro the banner's short text, naming only the tools on offer
 * @var bool   $showBanner
 * @var string $back
 */
?>
<div id="consent-state" hidden data-consent="<?= esc(json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 'attr'); ?>"></div>
<?php if ($showBanner): ?>
    <section class="fixed inset-x-0 bottom-0 z-50 max-h-[80vh] overflow-y-auto border-t border-control bg-canvas shadow-2xl" role="region" aria-labelledby="consent-title" data-consent-banner>
        <div class="container-shop py-4">
            <h2 id="consent-title" class="sr-only"><?= esc(lang('Consent.banner.title')); ?></h2>
            <?= view('IgniterShop\Consent\Views\Shop\_form', ['current' => ['analytics' => false, 'marketing' => false], 'offer' => $offer, 'back' => $back, 'idPrefix' => 'consent-banner', 'open' => false, 'intro' => $intro], ['saveData' => false]); ?>
        </div>
    </section>
<?php endif; ?>
