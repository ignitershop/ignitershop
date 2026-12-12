<?php

/**
 * "What happens next", while the order is not shipped: what the shop does
 * now, the expected dispatch date (when there is one) and the made-to-order
 * text. An installation can override this partial.
 *
 * @var array{awaitingPayment: bool, days: int|null, date: \CodeIgniter\I18n\Time|null, note: string} $nextSteps
 * @var bool                                                                                       $owner
 */
?>
<section class="mt-6 <?= $owner ? 'panel px-5 py-4' : 'rounded-md bg-stone-50 px-4 py-3'; ?>" data-next-steps aria-labelledby="next-steps-title">
    <h2 class="font-semibold" id="next-steps-title"><?= esc(lang('Orders.nextSteps.title')); ?></h2>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
        <?php if ($nextSteps['awaitingPayment']) : ?>
            <li data-next-step="payment"><?= esc(lang('Orders.nextSteps.awaitingPayment')); ?></li>
            <?php if ($nextSteps['days'] !== null) : ?>
                <li data-next-step="dispatch"><?= esc(lang('Orders.nextSteps.afterPayment', [$nextSteps['days']])); ?></li>
            <?php endif; ?>
        <?php else : ?>
            <li data-next-step="preparing"><?= esc(lang('Orders.nextSteps.preparing')); ?></li>
            <?php if ($nextSteps['date'] !== null) : ?>
                <li data-next-step="dispatch"><?= esc(lang('Orders.nextSteps.dispatchBy', [$nextSteps['date']->toLocalizedString(lang('App.formats.date'))])); ?></li>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($nextSteps['note'] !== '') : ?>
            <li data-next-step="note" class="whitespace-pre-line"><?= esc($nextSteps['note']); ?></li>
        <?php endif; ?>
        <li data-next-step="email"><?= esc(lang('Orders.nextSteps.email')); ?></li>
    </ul>
</section>
