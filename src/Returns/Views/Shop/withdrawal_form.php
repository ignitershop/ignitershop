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
 */
$oldQuantities = old('quantities');
$oldQuantities = is_array($oldQuantities) ? $oldQuantities : [];
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.withdrawal.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="mx-auto max-w-3xl px-6 py-12">
    <h1 class="text-4xl sm:text-5xl"><?= esc(lang('Returns.withdrawal.title')); ?></h1>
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
        <form method="post" action="<?= esc(url_to('withdrawal-submit', $order->public_id), 'attr'); ?>" class="mt-8 space-y-8">
            <?= csrf_field(); ?>

            <fieldset>
                <legend class="font-semibold"><?= esc(lang('Returns.withdrawal.items')); ?></legend>
                <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.withdrawal.itemsHint')); ?></p>
                <table class="mt-4 w-full text-left text-sm">
                    <thead class="border-b border-stone-200 text-stone-600">
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-medium"><?= esc(lang('Returns.fields.item')); ?></th>
                            <th scope="col" class="py-2 pr-4 text-right font-medium"><?= esc(lang('Returns.fields.unitPrice')); ?></th>
                            <th scope="col" class="py-2 font-medium"><?= esc(lang('Returns.fields.quantity')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eligible as $line) : ?>
                            <?php $item = $line['item']; $fieldId = 'withdrawal-item-' . $item->id; ?>
                            <tr class="border-b border-stone-100">
                                <td class="py-2 pr-4">
                                    <label for="<?= esc($fieldId, 'attr'); ?>"><?= esc($item->name); ?><?php if ($item->variant_label !== null) : ?> <span class="text-stone-600">(<?= esc($item->variant_label); ?>)</span><?php endif; ?></label>
                                </td>
                                <td class="py-2 pr-4 text-right"><?= esc(format_money($item->unit_price_gross)); ?></td>
                                <td class="py-2">
                                    <input type="number" id="<?= esc($fieldId, 'attr'); ?>" name="quantities[<?= esc((string) $item->id, 'attr'); ?>]"
                                        min="0" max="<?= esc((string) $line['quantity'], 'attr'); ?>" step="1"
                                        value="<?= esc((string) ($oldQuantities[(string) $item->id] ?? $line['quantity']), 'attr'); ?>"
                                        class="w-20 rounded-md border border-stone-300 px-2 py-1">
                                    <span class="text-stone-600">/ <?= esc((string) $line['quantity']); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </fieldset>

            <div>
                <label for="withdrawal-reason" class="block text-sm font-medium"><?= esc(lang('Returns.fields.reason')); ?></label>
                <textarea id="withdrawal-reason" name="reason" rows="3" maxlength="2000" placeholder="<?= esc(lang('Returns.placeholders.reason'), 'attr'); ?>" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2"><?= esc((string) old('reason')); ?></textarea>
                <p class="mt-1 text-sm text-stone-600"><?= esc(lang('Returns.withdrawal.reasonHint')); ?></p>
            </div>

            <?php if ($asksIban) : ?>
                <div>
                    <label for="withdrawal-iban" class="block text-sm font-medium"><?= esc(lang('Returns.fields.iban')); ?><?= $needsIban ? ' *' : ''; ?></label>
                    <input type="text" id="withdrawal-iban" name="iban" maxlength="42" autocomplete="off" value="<?= esc((string) old('iban'), 'attr'); ?>" placeholder="<?= esc(lang('Returns.placeholders.iban'), 'attr'); ?>"<?= $needsIban ? ' required' : ''; ?>
                        class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2 font-mono">
                    <p class="mt-1 text-sm text-stone-600"><?= esc(lang($needsIban ? 'Returns.withdrawal.ibanHint' : 'Returns.withdrawal.ibanOptionalHint')); ?></p>
                </div>
            <?php endif; ?>

            <div class="rounded-md border border-stone-200 p-4 text-sm">
                <p><?= esc(lang('Returns.withdrawal.confirmationTo', [$order->email])); ?></p>
                <label class="mt-3 flex items-start gap-2">
                    <input type="checkbox" name="confirm" value="1" class="mt-1" required>
                    <span><?= esc(lang('Returns.withdrawal.confirm', [$order->number])); ?></span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary" data-withdrawal-submit><?= esc(lang('Returns.withdrawal.submit')); ?></button>
        </form>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
