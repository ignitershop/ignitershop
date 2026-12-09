<?php
/**
 * What a withdrawal contains.
 *
 * @var \IgniterShop\Returns\Entities\Withdrawal $withdrawal
 * @var string|null                          $iban       masked
 */
?>
<dl class="mt-4 grid gap-2 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-6" data-withdrawal-details>
    <dt class="text-stone-600"><?= esc(lang('Returns.fields.submittedAt')); ?></dt>
    <dd><?= esc($withdrawal->submitted_at->toLocalizedString(lang('App.formats.dateTimeSeconds'))); ?></dd>
    <dt class="text-stone-600"><?= esc(lang('Returns.fields.status')); ?></dt>
    <dd><?= esc($withdrawal->status()->label()); ?></dd>
    <dt class="text-stone-600"><?= esc(lang('Returns.fields.items')); ?></dt>
    <dd>
        <ul>
            <?php foreach ($withdrawal->items as $line) : ?>
                <li><?= esc($line['quantity'] . ' × ' . $line['name']); ?><?php if (($line['variant_label'] ?? null) !== null) : ?> (<?= esc((string) $line['variant_label']); ?>)<?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </dd>
    <?php if ($withdrawal->reason !== null) : ?>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.reason')); ?></dt>
        <dd class="whitespace-pre-line"><?= esc($withdrawal->reason); ?></dd>
    <?php endif; ?>
    <?php if ($iban !== null) : ?>
        <dt class="text-stone-600"><?= esc(lang('Returns.fields.iban')); ?></dt>
        <dd class="font-mono"><?= esc($iban); ?></dd>
    <?php endif; ?>
</dl>
