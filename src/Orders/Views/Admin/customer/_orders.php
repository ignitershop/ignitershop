<?php

/**
 * The orders card of the admin customer detail (CustomerPanels::orders).
 *
 * @var list<\IgniterShop\Orders\Entities\Order> $orders
 * @var int                                      $revenue
 * @var bool                                     $canSeeOrders
 */
$date = static fn (?\CodeIgniter\I18n\Time $time): string => $time === null ? '—' : $time->toLocalizedString(lang('App.formats.dateTime'));
?>
                <div class="card mb-3" data-orders>
                    <div class="card-header">
                        <h3 class="card-title"><?= lang('Orders.customer.title'); ?></h3>
                        <div class="card-actions text-secondary"><?= esc(lang('Orders.customer.summary', [count($orders), format_money($revenue)])); ?></div>
                    </div>
                    <?php if ($orders === []): ?>
                        <div class="card-body text-secondary"><?= lang('Orders.customer.none'); ?></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                <tr>
                                    <th><?= lang('Orders.fields.number'); ?></th>
                                    <th><?= lang('Orders.fields.placed_at'); ?></th>
                                    <th><?= lang('Orders.fields.status'); ?></th>
                                    <th><?= lang('Orders.fields.payment_status'); ?></th>
                                    <th class="text-end"><?= lang('Orders.fields.total'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td>
                                            <?php if ($canSeeOrders): ?>
                                                <a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a>
                                            <?php else: ?>
                                                <?= esc($order->number); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= esc($date($order->placed_at)); ?></td>
                                        <td><span class="badge <?= esc($order->status()->badge(), 'attr'); ?>"><?= esc($order->status()->label()); ?></span></td>
                                        <td><span class="badge <?= esc($order->paymentStatus()->badge(), 'attr'); ?>"><?= esc($order->paymentStatus()->label()); ?></span></td>
                                        <td class="text-end"><?= esc(format_money($order->total_gross)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
