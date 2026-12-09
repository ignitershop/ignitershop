<?php

/**
 * The invoices card of the admin customer detail (CustomerInvoices::admin).
 *
 * @var list<\IgniterShop\Invoices\Entities\Invoice> $invoices
 * @var array<int, string>                           $orderNumbers order id => number
 * @var bool                                         $canSeeOrders
 */
?>
                <div class="card mb-3" data-invoices>
                    <div class="card-header"><h3 class="card-title"><?= lang('Invoices.customer.title'); ?></h3></div>
                    <?php if ($invoices === []): ?>
                        <div class="card-body text-secondary"><?= lang('Invoices.customer.none'); ?></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                <tr>
                                    <th><?= lang('Invoices.fields.number'); ?></th>
                                    <th><?= lang('Invoices.fields.type'); ?></th>
                                    <th><?= lang('Orders.fields.number'); ?></th>
                                    <th><?= lang('Invoices.fields.issued_at'); ?></th>
                                    <th class="text-end"><?= lang('Invoices.fields.total'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($invoices as $invoice): ?>
                                    <tr>
                                        <td>
                                            <?php if ($canSeeOrders): ?>
                                                <a href="<?= url_to('admin-invoice-show', $invoice->id); ?>"><?= esc($invoice->number); ?></a>
                                            <?php else: ?>
                                                <?= esc($invoice->number); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= esc($invoice->type()->label()); ?></td>
                                        <td><?= esc($orderNumbers[$invoice->order_id] ?? ''); ?></td>
                                        <td><?= esc($invoice->issued_at->toLocalizedString(lang('App.formats.date'))); ?></td>
                                        <td class="text-end"><?= esc(format_money($invoice->total_gross)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
