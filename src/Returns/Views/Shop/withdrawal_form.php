<?php
/**
 * The online withdrawal form.
 *
 * @var \IgniterShop\Orders\Entities\Order                                         $order
 * @var bool                                                                   $open
 * @var \CodeIgniter\I18n\Time|null                                            $deadline
 * @var list<array{item: \IgniterShop\Orders\Entities\OrderItem, quantity: int}>   $eligible
 * @var bool                                                                   $hasMadeToMeasure
 * @var bool                                                                   $asksIban
 * @var bool                                                                   $needsIban
 * @var int                                                                    $withdrawalDays
 * @var array<int, string>                                                     $itemImages image URL by order item id
 * @var bool                                                                   $owner      the signed-in owner, on the account layout
 * @var string                                                                 $orderUrl   the order page
 */
$oldQuantities = old('quantities');
$oldQuantities = is_array($oldQuantities) ? $oldQuantities : [];
// An unticked box posts nothing, so a re-shown form tells a posted one apart by this marker
$wasPosted = old('quantities_sent') === '1';
?>
<?= $this->extend($owner ? config('Layouts')->account : config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.withdrawal.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
    <p class="mb-4 text-sm"><a href="<?= esc($orderUrl, 'attr'); ?>" class="underline underline-offset-4" data-back-to-order><span aria-hidden="true">←</span> <?= esc(lang('Returns.orderLink', [$order->number])); ?></a></p>

    <h1 class="text-3xl sm:text-4xl"><?= esc(lang('Returns.withdrawal.title')); ?></h1>
    <p class="mt-2 text-stone-700"><?= esc(lang('Returns.withdrawal.forOrder', [$order->number])); ?></p>

    <p class="mt-4 text-sm" data-withdrawal-deadline>
        <?php if ($deadline !== null) : ?>
            <?= esc(lang($open ? 'Returns.withdrawal.deadline' : 'Returns.withdrawal.deadlinePassed', [$deadline->toLocalizedString(lang('App.formats.date')), $withdrawalDays])); ?>
        <?php else : ?>
            <?= esc(lang('Returns.withdrawal.deadlineAfterDelivery', [$withdrawalDays])); ?>
        <?php endif; ?>
    </p>

    <?php if ($hasMadeToMeasure) : ?>
        <p class="mt-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900" data-made-to-measure><?= esc(lang('Returns.withdrawal.madeToMeasure')); ?></p>
    <?php endif; ?>

    <?php if (! $open) : ?>
        <p class="mt-6 text-stone-700"><?= esc(lang('Returns.withdrawal.closed')); ?></p>
    <?php elseif ($eligible === []) : ?>
        <p class="mt-6 text-stone-700"><?= esc(lang('Returns.withdrawal.nothingLeft')); ?></p>
    <?php else : ?>
        <form method="post" action="<?= esc(url_to('withdrawal-submit', $order->public_id), 'attr'); ?>" class="mt-8 space-y-4">
            <?= csrf_field(); ?>
            <input type="hidden" name="quantities_sent" value="1">

            <fieldset class="panel px-5 py-4">
                <legend class="float-left w-full font-semibold"><?= esc(lang('Returns.withdrawal.items')); ?></legend>
                <p class="clear-both pt-1 text-sm text-ink-muted"><?= esc(lang('Returns.withdrawal.itemsHint')); ?></p>
                <ul class="mt-2 divide-y divide-line">
                    <?php foreach ($eligible as $line) : ?>
                        <?php $item = $line['item']; $fieldId = 'withdrawal-item-' . $item->id; $name = 'quantities[' . $item->id . ']'; ?>
                        <li class="flex items-center gap-3 py-3 text-sm">
                            <?php if (isset($itemImages[$item->id])) : ?>
                                <img src="<?= esc($itemImages[$item->id], 'attr'); ?>" alt="" width="64" height="64" loading="lazy" class="size-16 shrink-0 rounded-control object-cover" data-item-image>
                            <?php endif; ?>
                            <label for="<?= esc($fieldId, 'attr'); ?>" class="min-w-0 flex-1">
                                <span class="block font-medium"><?= esc($item->name); ?></span>
                                <?php if ($item->variant_label !== null) : ?><span class="block text-xs text-ink-muted"><?= esc($item->variant_label); ?></span><?php endif; ?>
                                <span class="block text-xs text-ink-muted"><?= esc(format_money($item->unit_price_gross)); ?></span>
                            </label>
                            <?php if ($line['quantity'] === 1) : ?>
                                <?php /* A single piece is a tick; the server reads a missing key as none */ ?>
                                <label class="flex shrink-0 items-center gap-2 font-medium">
                                    <input type="checkbox" id="<?= esc($fieldId, 'attr'); ?>" name="<?= esc($name, 'attr'); ?>" value="1"<?= (! $wasPosted || (int) ($oldQuantities[(string) $item->id] ?? 0) > 0) ? ' checked' : ''; ?>>
                                    <?= esc(lang('Returns.withdrawal.returning')); ?>
                                </label>
                            <?php else : ?>
                                <span class="shrink-0 whitespace-nowrap">
                                    <input type="number" id="<?= esc($fieldId, 'attr'); ?>" name="<?= esc($name, 'attr'); ?>"
                                        min="0" max="<?= esc((string) $line['quantity'], 'attr'); ?>" step="1"
                                        value="<?= esc((string) ($oldQuantities[(string) $item->id] ?? $line['quantity']), 'attr'); ?>"
                                        class="w-20 rounded-md border border-stone-300 px-2 py-1">
                                    <span class="text-ink-muted">/ <?= esc((string) $line['quantity']); ?></span>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </fieldset>

            <div class="panel px-5 py-4">
                <label for="withdrawal-reason" class="block text-sm font-medium"><?= esc(lang('Returns.fields.reason')); ?></label>
                <textarea id="withdrawal-reason" name="reason" rows="3" maxlength="2000" placeholder="<?= esc(lang('Returns.placeholders.reason'), 'attr'); ?>" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2"><?= esc((string) old('reason')); ?></textarea>
                <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.withdrawal.reasonHint')); ?></p>
            </div>

            <?php if ($asksIban) : ?>
                <div class="panel px-5 py-4">
                    <label for="withdrawal-iban" class="block text-sm font-medium"><?= esc(lang('Returns.fields.iban')); ?><?= $needsIban ? ' *' : ''; ?></label>
                    <input type="text" id="withdrawal-iban" name="iban" maxlength="42" autocomplete="off" value="<?= esc((string) old('iban'), 'attr'); ?>" placeholder="<?= esc(lang('Returns.placeholders.iban'), 'attr'); ?>"<?= $needsIban ? ' required' : ''; ?>
                        class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono">
                    <p class="mt-1 text-sm text-stone-600"><?= esc(lang($needsIban ? 'Returns.withdrawal.ibanHint' : 'Returns.withdrawal.ibanOptionalHint')); ?></p>
                </div>
            <?php endif; ?>

            <div class="panel px-5 py-4 text-sm">
                <p><?= esc(lang('Returns.withdrawal.confirmationTo', [$order->email])); ?></p>
                <label class="mt-3 flex items-start gap-2">
                    <input type="checkbox" name="confirm" value="1" class="mt-1" required>
                    <span><?= esc(lang('Returns.withdrawal.confirm', [$order->number])); ?></span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary" data-withdrawal-submit><?= esc(lang('Returns.withdrawal.submit')); ?></button>
        </form>
    <?php endif; ?>
<?= $this->endSection(); ?>

<?php if (! $owner) : ?>
<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <?= $this->renderSection('content'); ?>
</main>
<?= $this->endSection(); ?>
<?php endif; ?>
