<?php

/**
 * How to pay an order that awaits payment, with the payment QR code of a
 * bank transfer. The QR is an inline SVG without style attributes (CSP).
 *
 * @var bool $owner the signed-in owner, on the account layout
 * @var array{message: string, rows: list<array{label: string, value: string}>, qr: \IgniterShop\Payments\Data\PaymentQr|null} $instructions
 */
?>
<section class="mt-8 <?= $owner ? 'panel px-5 py-4' : 'rounded-md border border-stone-200 p-4'; ?>" data-payment-instructions>
    <h2 class="font-semibold"><?= esc(lang('Orders.payment.title')); ?></h2>
    <p class="mt-2 text-sm"><?= esc($instructions['message']); ?></p>
    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <?php if ($instructions['rows'] !== []) : ?>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <?php foreach ($instructions['rows'] as $row) : ?>
                    <dt class="text-stone-600"><?= esc($row['label']); ?></dt>
                    <dd class="font-mono"><?= esc($row['value']); ?></dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <?php if ($instructions['qr'] !== null) : ?>
            <figure class="flex w-44 shrink-0 flex-col items-center gap-2" data-payment-qr>
                <?= $instructions['qr']->svg('size-44'); ?>
                <figcaption class="text-center text-xs text-stone-600"><?= esc($instructions['qr']->caption); ?></figcaption>
            </figure>
        <?php endif; ?>
    </div>
</section>
