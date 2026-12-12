<?php

/**
 * The cookie settings page: what each category is for, the tools in use,
 * and the form to change or withdraw consent.
 *
 * @var IgniterShop\Consent\Libraries\ConsentChoice|null                          $choice
 * @var array{analytics: bool, ads: bool, meta: bool, umami: bool}            $tools
 * @var array<string, string>                                                    $offer category => names of its tools
 */
$current = ['analytics' => $choice?->analytics ?? false, 'marketing' => $choice?->marketing ?? false];
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Consent.page.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-3xl py-12">
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Consent.page.title')); ?></h1>
    <p class="mt-4"><?= esc(lang('Consent.page.intro')); ?></p>

    <?php if ($choice !== null): ?>
        <p class="mt-4 text-sm text-ink-muted" data-consent-current><?= esc(lang('Consent.page.current', [
            lang($choice->analytics ? 'Consent.page.yes' : 'Consent.page.no'),
            lang($choice->marketing ? 'Consent.page.yes' : 'Consent.page.no'),
            format_date((new DateTimeImmutable())->setTimestamp($choice->decidedAt)),
        ])); ?></p>
    <?php endif; ?>

    <h2 class="mt-8 text-xl font-semibold"><?= esc(lang('Consent.page.tools')); ?></h2>
    <ul class="mt-3 list-disc space-y-1 pl-5">
        <li><?= esc(lang('Consent.page.toolNecessary')); ?></li>
        <?php if ($tools['umami']): ?><li><?= esc(lang('Consent.page.toolUmami')); ?></li><?php endif; ?>
        <?php if ($tools['analytics']): ?><li><?= esc(lang('Consent.page.toolGa')); ?></li><?php endif; ?>
        <?php if ($tools['ads']): ?><li><?= esc(lang('Consent.page.toolAds')); ?></li><?php endif; ?>
        <?php if ($tools['meta']): ?><li><?= esc(lang('Consent.page.toolMeta')); ?></li><?php endif; ?>
    </ul>

    <div class="mt-8 rounded-card border border-control p-5">
        <?= view('IgniterShop\Consent\Views\Shop\_form', ['current' => $current, 'offer' => $offer, 'back' => '/cookies', 'idPrefix' => 'consent-page', 'open' => true], ['saveData' => false]); ?>
    </div>
</main>
<?= $this->endSection(); ?>
