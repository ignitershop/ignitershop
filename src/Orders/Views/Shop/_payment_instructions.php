<?php

/**
 * How to pay an order that awaits payment, with the payment QR code of a
 * bank transfer. The QR is an inline SVG without style attributes (CSP).
 * The values are in the body font, the label above the value on a phone, and
 * the IBAN never wraps; a copy button (copyValue, public/assets/js/shop-ui.js)
 * appears for the rows that carry a `copy` value, and only with JavaScript.
 *
 * @var bool $owner the signed-in owner, on the account layout
 * @var array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>, qr: \IgniterShop\Payments\Data\PaymentQr|null} $instructions
 */
?>
<section class="mt-8 <?= $owner ? 'panel px-5 py-4' : 'rounded-md border border-stone-200 p-4'; ?>" data-payment-instructions x-data="copyValue" data-copied="<?= esc(lang('Orders.payment.copied'), 'attr'); ?>" data-failed="<?= esc(lang('Orders.payment.copyFailed'), 'attr'); ?>">
    <h2 class="font-semibold"><?= esc(lang('Orders.payment.title')); ?></h2>
    <p class="mt-2 text-sm"><?= esc($instructions['message']); ?></p>
    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <?php if ($instructions['rows'] !== []) : ?>
            <div class="min-w-0">
                <dl class="grid gap-y-3 text-sm tabular-nums sm:grid-cols-[auto_1fr] sm:gap-x-4 sm:gap-y-2">
                    <?php foreach ($instructions['rows'] as $row) : ?>
                        <div class="sm:contents" data-payment-row="<?= esc($row['key'] ?? '', 'attr'); ?>">
                            <dt class="text-stone-600"><?= esc($row['label']); ?></dt>
                            <dd class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="<?= ($row['key'] ?? null) === 'iban' ? 'whitespace-nowrap' : 'break-words'; ?>" data-payment-value><?= esc($row['value']); ?></span>
                                <?php if (($row['copy'] ?? null) !== null) : ?>
                                    <span hidden data-copy-action>
                                        <button type="button" class="btn btn-secondary btn-sm" data-copy="<?= esc((string) $row['copy'], 'attr'); ?>" aria-label="<?= esc(lang('Orders.payment.copyLabel', [$row['label']]), 'attr'); ?>" x-on:click="copy"><?= esc(lang('Orders.payment.copy')); ?></button>
                                    </span>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <p role="status" aria-live="polite" class="mt-2 min-h-5 text-xs text-stone-700" hidden data-copy-status x-text="message"></p>
            </div>
        <?php endif; ?>
        <?php if ($instructions['qr'] !== null) : ?>
            <figure class="flex w-44 shrink-0 flex-col items-center gap-2" data-payment-qr>
                <?= $instructions['qr']->svg('size-44'); ?>
                <figcaption class="text-center text-xs text-stone-600"><?= esc($instructions['qr']->caption); ?></figcaption>
            </figure>
        <?php endif; ?>
    </div>
</section>
