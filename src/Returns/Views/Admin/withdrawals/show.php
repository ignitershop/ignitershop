<?php
/**
 * @var \IgniterShop\Returns\Entities\Withdrawal          $withdrawal
 * @var \IgniterShop\Orders\Entities\Order                $order
 * @var string|null                                   $iban
 * @var list<\IgniterShop\Returns\Enums\WithdrawalStatus> $next
 * @var array{items: int, shipping: int, total: int}  $amounts what the withdrawal refunds (WithdrawalRefund)
 * @var array{payment: \IgniterShop\Orders\Entities\PaymentTransaction, refundable: int, suggested: int}|null $refund
 * @var string $refundUrl
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.admin.withdrawal', [$order->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-withdrawals'); ?>"><?= lang('Returns.admin.withdrawals'); ?></a></div>
                <h2 class="page-title"><?= esc(lang('Returns.admin.withdrawal', [$order->number])); ?></h2>
            </div>
            <div class="col-auto">
                <span class="badge <?= esc($withdrawal->status()->badge(), 'attr'); ?>" data-withdrawal-status><?= esc($withdrawal->status()->label()); ?></span>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><?= lang('Returns.fields.items'); ?></h3></div>
                    <div class="table-responsive">
                        <table class="table card-table">
                            <thead>
                            <tr>
                                <th><?= lang('Returns.fields.item'); ?></th>
                                <th><?= lang('Returns.fields.sku'); ?></th>
                                <th class="text-end"><?= lang('Returns.fields.quantity'); ?></th>
                                <th class="text-end"><?= lang('Returns.fields.unitPrice'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($withdrawal->items as $line) : ?>
                                <tr>
                                    <td><?= esc($line['name']); ?><?php if (($line['variant_label'] ?? null) !== null) : ?><div class="text-secondary"><?= esc((string) $line['variant_label']); ?></div><?php endif; ?></td>
                                    <td><code><?= esc($line['sku']); ?></code></td>
                                    <td class="text-end"><?= esc((string) $line['quantity']); ?></td>
                                    <td class="text-end"><?= esc(format_money((int) $line['unit_price_gross'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-4"><?= lang('Returns.fields.value'); ?></dt><dd class="col-8"><?= esc(format_money($amounts['items'])); ?></dd>
                            <?php if ($amounts['shipping'] > 0) : ?>
                                <dt class="col-4"><?= lang('Returns.fields.shippingRefund'); ?></dt><dd class="col-8" data-shipping-refund><?= esc(format_money($amounts['shipping'])); ?> <span class="text-secondary">(<?= esc($order->shipping_method_name); ?>)</span></dd>
                            <?php endif; ?>
                            <dt class="col-4"><?= lang('Returns.fields.refundTotal'); ?></dt><dd class="col-8"><strong data-refund-total><?= esc(format_money($amounts['total'])); ?></strong></dd>
                            <dt class="col-4"><?= lang('Returns.fields.reason'); ?></dt><dd class="col-8"><?= nl2br(esc((string) ($withdrawal->reason ?? '—'))); ?></dd>
                            <dt class="col-4"><?= lang('Returns.fields.iban'); ?></dt><dd class="col-8"><code data-iban><?= esc($iban ?? '—'); ?></code></dd>
                            <dt class="col-4"><?= lang('Returns.fields.note'); ?></dt><dd class="col-8"><?= nl2br(esc((string) ($withdrawal->resolution ?? '—'))); ?></dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <?php if ($next !== []) : ?>
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><?= lang('Returns.admin.changeStatus'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-withdrawal-status', $withdrawal->id); ?>" class="card-body">
                            <?= csrf_field(); ?>
                            <div class="mb-2">
                                <label class="form-label" for="withdrawal-status"><?= lang('Returns.fields.status'); ?></label>
                                <select id="withdrawal-status" name="status" class="form-select">
                                    <?php foreach ($next as $case) : ?>
                                        <option value="<?= esc($case->value, 'attr'); ?>"><?= esc($case->label()); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="withdrawal-note"><?= lang('Returns.fields.note'); ?></label>
                                <textarea id="withdrawal-note" name="resolution" rows="3" maxlength="2000" class="form-control" aria-describedby="withdrawal-note-hint"></textarea>
                                <p class="form-hint" id="withdrawal-note-hint"><?= lang('Returns.admin.noteHint'); ?></p>
                            </div>
                            <button type="submit" class="btn btn-primary"><?= lang('Returns.admin.save'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>

                <?= $this->include('IgniterShop\Returns\Views\Admin\_refund'); ?>

                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Returns.fields.customer'); ?></h3></div>
                    <div class="card-body">
                        <p class="mb-1"><?= esc($withdrawal->name); ?></p>
                        <p class="mb-1"><a href="mailto:<?= esc($withdrawal->email, 'attr'); ?>"><?= esc($withdrawal->email); ?></a></p>
                        <p class="text-secondary mb-0"><?= lang('Returns.fields.order'); ?>: <a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a> (<?= esc($order->paymentStatus()->label()); ?>, <?= esc($order->payment_method_name); ?>)</p>
                        <p class="text-secondary mb-0"><?= lang('Returns.fields.submittedAt'); ?>: <?= esc($withdrawal->submitted_at->toLocalizedString(lang('App.formats.dateTimeSeconds'))); ?></p>
                        <p class="text-secondary mb-0"><?= lang('Returns.fields.ipAddress'); ?>: <?= esc((string) $withdrawal->ip_address); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
