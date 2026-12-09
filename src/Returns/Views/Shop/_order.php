<?php
/**
 * Withdrawal and complaints on the customer's order page.
 *
 * @var \IgniterShop\Orders\Entities\Order               $order
 * @var bool                                         $canWithdraw
 * @var bool                                         $open
 * @var \CodeIgniter\I18n\Time|null                  $deadline
 * @var bool                                         $hasMadeToMeasure
 * @var list<\IgniterShop\Returns\Entities\Withdrawal>   $withdrawals
 * @var list<\IgniterShop\Returns\Entities\Complaint>    $complaints
 * @var string                                       $withdrawalUrl
 * @var string|null                                  $complaintUrl
 * @var int                                          $withdrawalDays
 */
?>
<section class="mt-8 rounded-md border border-stone-200 p-4 text-sm" data-order-returns>
    <h2 class="font-semibold"><?= esc(lang('Returns.order.title')); ?></h2>

    <?php if ($canWithdraw) : ?>
        <p class="mt-2">
            <?php if ($deadline !== null) : ?>
                <?= esc(lang('Returns.withdrawal.deadline', [$deadline->toLocalizedString(lang('App.formats.date')), $withdrawalDays])); ?>
            <?php else : ?>
                <?= esc(lang('Returns.withdrawal.deadlineAfterDelivery', [$withdrawalDays])); ?>
            <?php endif; ?>
        </p>
        <p class="mt-3">
            <a href="<?= esc($withdrawalUrl, 'attr'); ?>" class="btn btn-primary" data-withdrawal-button><?= esc(lang('Returns.withdrawal.button')); ?></a>
        </p>
    <?php elseif (! $open && $deadline !== null) : ?>
        <p class="mt-2 text-stone-600"><?= esc(lang('Returns.withdrawal.deadlinePassed', [$deadline->toLocalizedString(lang('App.formats.date'))])); ?></p>
    <?php endif; ?>

    <?php if ($hasMadeToMeasure) : ?>
        <p class="mt-3 text-stone-700" data-made-to-measure><?= esc(lang('Returns.withdrawal.madeToMeasure')); ?></p>
    <?php endif; ?>

    <?php if ($withdrawals !== []) : ?>
        <ul class="mt-3 space-y-1" data-withdrawals>
            <?php foreach ($withdrawals as $withdrawal) : ?>
                <li><?= esc(lang('Returns.order.withdrawalLine', [$withdrawal->submitted_at->toLocalizedString(lang('App.formats.date')), $withdrawal->status()->label()])); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($complaintUrl !== null) : ?>
        <p class="mt-4"><a href="<?= esc($complaintUrl, 'attr'); ?>" class="underline underline-offset-4" data-complaint-link><?= esc(lang('Returns.complaint.button')); ?></a></p>
    <?php endif; ?>

    <?php if ($complaints !== []) : ?>
        <ul class="mt-3 space-y-1" data-complaints>
            <?php foreach ($complaints as $complaint) : ?>
                <li><?= esc(lang('Returns.order.complaintLine', [$complaint->number, $complaint->item_name, $complaint->status()->label()])); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
