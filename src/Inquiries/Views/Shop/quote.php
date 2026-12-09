<?php
/**
 * The quote behind the signed link: price, production time, validity, the
 * made-to-measure notice (no right of withdrawal) before the customer
 * commits, and "Order".
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 * @var bool                                $expired
 * @var bool                                $canAccept
 * @var bool                                $canAddBack
 * @var string|null                         $acceptUrl
 * @var bool                                $vatPayer
 * @var string|null                         $vatRate
 * @var array<string, string>               $errors
 */
$until  = $inquiry->validUntilTime();
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Inquiries.quote.title', [$inquiry->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <h1 class="text-4xl sm:text-5xl"><?= esc(lang('Inquiries.quote.title', [$inquiry->number])); ?></h1>
    <p class="mt-4 text-stone-700"><?= esc($inquiry->text('quote.intro')); ?></p>

    <?php if ($errors !== []) : ?>
        <div role="alert" class="mt-6 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800">
            <?php foreach ($errors as $message) : ?>
                <p><?= esc($message); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="mt-8">
        <?= $this->include('IgniterShop\Inquiries\Views\Shop\_details'); ?>
    </div>

    <dl class="mt-8 grid gap-2 rounded-md border border-stone-200 p-4 sm:grid-cols-[auto_1fr] sm:gap-x-6" data-quote>
        <dt class="text-stone-600"><?= esc(lang('Inquiries.quote.unitPrice')); ?></dt>
        <dd><?= esc(format_money((int) $inquiry->price_gross)); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Inquiries.quote.total')); ?></dt>
        <dd class="text-lg font-semibold" data-quote-total><?= esc(format_money($inquiry->totalGross())); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Inquiries.quote.productionTime')); ?></dt>
        <dd><?= esc(lang('Inquiries.quote.productionDays', [(int) $inquiry->production_days])); ?></dd>
        <dt class="text-stone-600"><?= esc(lang('Inquiries.quote.validUntil')); ?></dt>
        <dd><?= esc($until !== null ? $until->toLocalizedString(lang('App.formats.date')) : ''); ?></dd>
        <?php if ($inquiry->quote_message !== null) : ?>
            <dt class="text-stone-600"><?= esc(lang('Inquiries.quote.message')); ?></dt>
            <dd class="whitespace-pre-line"><?= esc($inquiry->quote_message); ?></dd>
        <?php endif; ?>
    </dl>
    <p class="mt-2 text-sm text-stone-600">
        <?= esc($vatPayer && $vatRate !== null ? lang('Inquiries.quote.vatIncluded', [$vatRate]) : lang('Inquiries.quote.notVatPayer')); ?>
    </p>

    <?php if ($inquiry->isOrdered()) : ?>
        <p role="status" class="mt-8 rounded-md bg-green-50 px-4 py-3 text-green-900"><?= esc(lang('Inquiries.quote.ordered')); ?></p>
    <?php elseif ($inquiry->isDeclined()) : ?>
        <p role="status" class="mt-8 rounded-md bg-stone-100 px-4 py-3"><?= esc(lang('Inquiries.quote.declined')); ?></p>
    <?php elseif ($expired) : ?>
        <p role="status" class="mt-8 rounded-md bg-amber-50 px-4 py-3 text-amber-900" data-quote-expired><?= esc(lang('Inquiries.quote.expired', [$until !== null ? $until->toLocalizedString(lang('App.formats.date')) : ''])); ?></p>
    <?php elseif ($acceptUrl !== null) : ?>
        <?php if ($canAddBack && $inquiry->accepted_at !== null) : ?>
            <p role="status" class="mt-8 rounded-md bg-green-50 px-4 py-3 text-green-900"><?= esc(lang('Inquiries.quote.accepted', [$inquiry->accepted_at->toLocalizedString(lang('App.formats.date'))])); ?></p>
        <?php endif; ?>

        <form method="post" action="<?= esc($acceptUrl, 'attr'); ?>" class="mt-8 space-y-4" data-quote-accept>
            <?= csrf_field(); ?>
            <input type="hidden" name="revision" value="<?= esc((string) $inquiry->quote_revision, 'attr'); ?>">

            <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" data-no-withdrawal><?= esc($inquiry->text('quote.noWithdrawal')); ?></p>

            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="confirm" value="1" required class="mt-1">
                <span><?= esc($inquiry->text('quote.confirm')); ?></span>
            </label>

            <button type="submit" class="btn btn-primary"><?= esc(lang($canAccept ? 'Inquiries.quote.order' : 'Inquiries.quote.addAgain')); ?></button>
            <p class="text-sm text-stone-600"><?= esc(lang('Inquiries.quote.orderHint')); ?></p>
        </form>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
