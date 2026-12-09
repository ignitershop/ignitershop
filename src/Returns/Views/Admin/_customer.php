<?php

/**
 * The withdrawals and complaints card of the admin customer detail
 * (CustomerReturns::admin).
 *
 * @var list<\IgniterShop\Returns\Entities\Withdrawal> $withdrawals
 * @var list<\IgniterShop\Returns\Entities\Complaint>  $complaints
 * @var array<int, string>                             $orderNumbers order id => number
 * @var bool                                           $canSeeOrders
 */
$date = static fn (?\CodeIgniter\I18n\Time $time): string => $time === null ? '—' : $time->toLocalizedString(lang('App.formats.dateTime'));
?>
                <div class="card" data-returns>
                    <div class="card-header"><h3 class="card-title"><?= lang('Returns.customer.title'); ?></h3></div>
                    <?php if ($withdrawals === [] && $complaints === []): ?>
                        <div class="card-body text-secondary"><?= lang('Returns.customer.none'); ?></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                <tr>
                                    <th><?= lang('Returns.customer.type'); ?></th>
                                    <th><?= lang('Orders.fields.number'); ?></th>
                                    <th><?= lang('Returns.customer.submitted'); ?></th>
                                    <th><?= lang('Orders.fields.status'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($withdrawals as $withdrawal): ?>
                                    <tr>
                                        <td>
                                            <?php if ($canSeeOrders): ?>
                                                <a href="<?= url_to('admin-withdrawal-show', $withdrawal->id); ?>"><?= lang('Returns.customer.withdrawal'); ?></a>
                                            <?php else: ?>
                                                <?= lang('Returns.customer.withdrawal'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= esc($orderNumbers[$withdrawal->order_id] ?? ''); ?></td>
                                        <td><?= esc($date($withdrawal->submitted_at)); ?></td>
                                        <td><span class="badge <?= esc($withdrawal->status()->badge(), 'attr'); ?>"><?= esc($withdrawal->status()->label()); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach ($complaints as $complaint): ?>
                                    <tr>
                                        <td>
                                            <?php if ($canSeeOrders): ?>
                                                <a href="<?= url_to('admin-complaint-show', $complaint->id); ?>"><?= esc(lang('Returns.customer.complaint', [$complaint->number])); ?></a>
                                            <?php else: ?>
                                                <?= esc(lang('Returns.customer.complaint', [$complaint->number])); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= esc($orderNumbers[$complaint->order_id] ?? ''); ?></td>
                                        <td><?= esc($date($complaint->submitted_at)); ?></td>
                                        <td><span class="badge <?= esc($complaint->status()->badge(), 'attr'); ?>"><?= esc($complaint->status()->label()); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
