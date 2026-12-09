<?php
/**
 * Withdrawals and complaints card on the admin order detail.
 *
 * @var list<\IgniterShop\Returns\Entities\Withdrawal> $withdrawals
 * @var list<\IgniterShop\Returns\Entities\Complaint>  $complaints
 * @var \CodeIgniter\I18n\Time|null                $deadline
 */
?>
<div class="card mt-3" data-order-returns>
    <div class="card-header"><h3 class="card-title"><?= lang('Returns.order.title'); ?></h3></div>
    <div class="card-body">
        <p class="text-secondary mb-2">
            <?php if ($deadline !== null) : ?>
                <?= esc(lang('Returns.admin.withdrawalDeadline', [$deadline->toLocalizedString(lang('App.formats.date'))])); ?>
            <?php else : ?>
                <?= lang('Returns.admin.notDelivered'); ?>
            <?php endif; ?>
        </p>
        <?php if ($withdrawals === [] && $complaints === []) : ?>
            <p class="mb-0"><?= lang('Returns.admin.none'); ?></p>
        <?php endif; ?>
        <?php foreach ($withdrawals as $withdrawal) : ?>
            <p class="mb-1"><a href="<?= url_to('admin-withdrawal-show', $withdrawal->id); ?>"><?= esc(lang('Returns.order.withdrawalLine', [$withdrawal->submitted_at->toLocalizedString(lang('App.formats.date')), $withdrawal->status()->label()])); ?></a></p>
        <?php endforeach; ?>
        <?php foreach ($complaints as $complaint) : ?>
            <p class="mb-1"><a href="<?= url_to('admin-complaint-show', $complaint->id); ?>"><?= esc(lang('Returns.order.complaintLine', [$complaint->number, $complaint->item_name, $complaint->status()->label()])); ?></a></p>
        <?php endforeach; ?>
    </div>
</div>
