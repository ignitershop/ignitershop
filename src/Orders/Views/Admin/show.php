<?php

use IgniterShop\Core\Libraries\CountryNames;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;

/**
 * @var \IgniterShop\Orders\Entities\Order                                                  $order
 * @var list<\IgniterShop\Orders\Entities\OrderItem>                                        $items
 * @var list<\IgniterShop\Orders\Data\TimelineEntry>                                        $timeline
 * @var array<string, string>                                                           $contact       values of the contact form
 * @var array<string, string>                                                           $contactErrors
 * @var array<int, string>                                                              $staff
 * @var list<\IgniterShop\Orders\Entities\Payment>                                          $payments
 * @var array{message: string, rows: list<array{key: string, label: string, value: string, copy: string|null}>}|null   $instructions
 * @var \IgniterShop\Orders\ViewModels\OrderActions                                          $actions
 * @var array<string, string>                                                           $paymentMethodNames code => name
 * @var string|null                                                                     $customerUrl   the customer's admin page, null without customers.manage
 * @var string                                                                          $locale        the admin's language, for country names
 * @var list<\IgniterShop\Orders\Entities\PaymentTransaction>                               $transactions
 * @var array<int, int>                                                                 $refundable
 */
$addresses = [
    lang('Orders.fields.billing_address')  => $order->billing_address,
    lang('Orders.fields.shipping_address') => $order->shipping_address,
];
$pickupPoint = $order->pickupPoint();
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Orders.admin.order', [$order->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div id="order-detail">
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-orders'); ?>"><?= lang('Orders.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc(lang('Orders.admin.order', [$order->number])); ?></h2>
            </div>
            <div class="col-auto">
                <span class="badge <?= esc($order->status()->badge(), 'attr'); ?>" data-order-status><?= esc($order->status()->label()); ?></span>
                <span class="badge <?= esc($order->paymentStatus()->badge(), 'attr'); ?>" data-payment-status><?= esc($order->paymentStatus()->label()); ?></span>
            </div>
            <div class="col-auto">
                <a href="<?= esc(url_to('admin-orders-packing-slips') . '?' . http_build_query(['order_ids' => [$order->id]]), 'attr'); ?>" class="btn" target="_blank" rel="noopener" hx-boost="false" data-packing-slip>
                    <?= icon('printer'); ?><?= lang('Orders.print.packingSlip'); ?>
                </a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><?= lang('Orders.fields.items'); ?></h3></div>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                            <tr>
                                <th><?= lang('Orders.fields.product'); ?></th>
                                <th class="text-end"><?= lang('Orders.fields.unit_price'); ?></th>
                                <th class="text-end"><?= lang('Orders.fields.quantity'); ?></th>
                                <?php if ($order->sellerIsVatPayer()): ?>
                                    <th class="text-end"><?= lang('Orders.fields.vat_rate'); ?></th>
                                <?php endif; ?>
                                <th class="text-end"><?= lang('Orders.fields.line_total'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td class="order-item-product"><?= esc($item->name); ?> <code class="ms-1 small" title="<?= esc(lang('Orders.fields.sku'), 'attr'); ?>"><?= esc($item->sku); ?></code><?php if ($item->variant_label !== null): ?><div class="text-secondary"><?= esc($item->variant_label); ?></div><?php endif; ?><?php if ($item->personalization !== null): ?><div class="mt-1" data-personalization><strong><?= lang('Orders.fields.personalization'); ?>:</strong><br><?= nl2br(esc($item->personalization)); ?></div><?php endif; ?><?php if ($item->is_made_to_measure): ?> <span class="badge" data-made-to-measure><?= lang('Orders.fields.made_to_measure'); ?></span><?php endif; ?></td>
                                    <td class="text-end"><?= esc(format_money($item->unit_price_gross)); ?></td>
                                    <td class="text-end"><?= esc((string) $item->quantity); ?></td>
                                    <?php if ($order->sellerIsVatPayer()): ?>
                                        <td class="text-end"><?= esc(format_percent((string) $item->vat_rate, $locale)); ?></td>
                                    <?php endif; ?>
                                    <td class="text-end"><?= esc(format_money($item->line_total_gross)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <?php if ($order->sellerIsVatPayer()): ?>
                                    <table class="table table-sm" data-vat-breakdown>
                                        <thead>
                                        <tr>
                                            <th><?= lang('Orders.fields.vat_rate'); ?></th>
                                            <th class="text-end"><?= lang('Orders.fields.net'); ?></th>
                                            <th class="text-end"><?= lang('Orders.fields.vat'); ?></th>
                                            <th class="text-end"><?= lang('Orders.fields.gross'); ?></th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($order->vat_breakdown as $row): ?>
                                            <tr>
                                                <td><?= esc(format_percent((string) $row['rate'], $locale)); ?></td>
                                                <td class="text-end"><?= esc(format_money((int) $row['net'])); ?></td>
                                                <td class="text-end"><?= esc(format_money((int) $row['vat'])); ?></td>
                                                <td class="text-end"><?= esc(format_money((int) $row['gross'])); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <p class="text-secondary" data-not-vat-payer><?= lang('Orders.notVatPayer'); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <dl class="row mb-0">
                                    <dt class="col-7"><?= lang('Orders.fields.subtotal'); ?></dt><dd class="col-5 text-end"><?= esc(format_money($order->subtotal_gross)); ?></dd>
                                    <dt class="col-7"><?= lang('Orders.fields.shipping'); ?> (<?= esc($order->shipping_method_name); ?>)</dt><dd class="col-5 text-end"><?= esc(format_money($order->shipping_gross)); ?></dd>
                                    <?php if ($order->payment_fee_gross > 0): ?>
                                        <dt class="col-7"><?= lang('Orders.fields.payment_fee'); ?> (<?= esc($order->payment_method_name); ?>)</dt><dd class="col-5 text-end"><?= esc(format_money($order->payment_fee_gross)); ?></dd>
                                    <?php endif; ?>
                                    <?php if ($order->discount_gross > 0): ?>
                                        <dt class="col-7"><?= lang('Orders.fields.discount'); ?><?php if ($order->coupon_code !== null): ?> (<?= esc($order->coupon_code); ?>)<?php endif; ?></dt><dd class="col-5 text-end">−<?= esc(format_money($order->discount_gross)); ?></dd>
                                    <?php endif; ?>
                                    <dt class="col-7"><?= lang('Orders.fields.total'); ?></dt><dd class="col-5 text-end"><strong><?= esc(format_money($order->total_gross)); ?></strong></dd>
                                    <?php if ($order->sellerIsVatPayer()): ?>
                                        <dt class="col-7"><?= lang('Orders.fields.vat_included'); ?></dt><dd class="col-5 text-end"><?= esc(format_money($order->total_vat)); ?></dd>
                                    <?php endif; ?>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Orders.admin.payments'); ?></h3></div>
                    <div class="table-responsive">
                        <table class="table card-table">
                            <thead>
                            <tr>
                                <th><?= lang('Orders.fields.payment_method'); ?></th>
                                <th><?= lang('Orders.fields.type'); ?></th>
                                <th><?= lang('Orders.fields.payment_status'); ?></th>
                                <th class="text-end"><?= lang('Orders.fields.amount'); ?></th>
                                <th><?= lang('Orders.fields.created_at'); ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?= esc($paymentMethodNames[$payment->payment_method_code] ?? $payment->payment_method_code); ?></td>
                                    <td><?= esc(lang('Orders.paymentTypes.' . $payment->type)); ?></td>
                                    <td><?= esc($payment->paymentStatus()->label()); ?></td>
                                    <td class="text-end"><?= esc(format_money($payment->amount)); ?></td>
                                    <td><?= esc((string) $payment->created_at?->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($instructions !== null): ?>
                        <?php $instructionsOpen = ! $order->isCancelled() && in_array($order->paymentStatus(), [PaymentStatus::Pending, PaymentStatus::Failed], true); ?>
                        <div class="card-body" data-payment-instructions>
                            <?php if (! $instructionsOpen): ?>
                                <details class="form-advanced" data-instructions-collapsed>
                                    <summary><?= lang('Orders.admin.paymentInstructions'); ?></summary>
                            <?php endif; ?>
                            <p class="text-secondary<?= $instructionsOpen ? '' : ' mt-2'; ?>"><?= esc($instructions['message']); ?></p>
                            <dl class="row mb-0">
                                <?php foreach ($instructions['rows'] as $row): ?>
                                    <dt class="col-4"><?= esc($row['label']); ?></dt><dd class="col-8"><code><?= esc($row['value']); ?></code></dd>
                                <?php endforeach; ?>
                            </dl>
                            <?php if (! $instructionsOpen): ?>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($transactions !== []): ?>
                    <?= $this->include('IgniterShop\Orders\Views\Admin\_transactions'); ?>
                <?php endif; ?>

                <?= $this->include('IgniterShop\Orders\Views\Admin\_timeline'); ?>
            </div>

            <div class="col-lg-4 order-first order-lg-last">
                <?php if ($order->note !== null): ?>
                    <div class="card mb-3" data-customer-note>
                        <div class="card-header"><h3 class="card-title"><?= lang('Orders.fields.note'); ?></h3></div>
                        <div class="card-body"><?= nl2br(esc($order->note)); ?></div>
                    </div>
                <?php endif; ?>

                <?= $this->include('IgniterShop\Orders\Views\Admin\_actions'); ?>

                <?php if (in_array($order->status(), [Status::Shipped, Status::Completed], true) || $order->tracking_number !== null): ?>
                    <div class="card mt-3" data-tracking>
                        <div class="card-header"><h3 class="card-title"><?= lang('Orders.fields.tracking'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-order-tracking', $order->id); ?>" class="card-body">
                            <?= csrf_field(); ?>
                            <div class="mb-2">
                                <label class="form-label" for="tracking-number"><?= lang('Orders.fields.tracking_number'); ?></label>
                                <input type="text" id="tracking-number" name="tracking_number" maxlength="64" class="form-control" value="<?= esc((string) $order->tracking_number, 'attr'); ?>" placeholder="<?= esc(lang('Orders.placeholders.tracking_number'), 'attr'); ?>">
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="tracking-url"><?= lang('Orders.fields.tracking_url'); ?></label>
                                <input type="url" id="tracking-url" name="tracking_url" maxlength="500" class="form-control" aria-describedby="tracking-url-hint" value="<?= esc((string) $order->tracking_url, 'attr'); ?>" placeholder="<?= esc(lang('Orders.placeholders.tracking_url'), 'attr'); ?>">
                                <p class="form-hint" id="tracking-url-hint"><?= lang('Orders.admin.trackingUrlHint'); ?></p>
                            </div>
                            <button type="submit" class="btn"><?= lang('Orders.admin.save'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>

                <?= slot('orders.admin.show', ['order' => $order]); ?>

                <?= view_cell('IgniterShop\Orders\Cells\ShipmentCard::admin', ['order' => $order]); ?>

                <div class="card mt-3">
                    <div class="card-header">
                        <h3 class="card-title"><?= lang('Orders.fields.customer'); ?></h3>
                        <?php if ($customerUrl !== null): ?>
                            <div class="card-actions"><a href="<?= esc($customerUrl, 'attr'); ?>" data-customer-link><?= lang('Orders.admin.customerProfile'); ?></a></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <p class="mb-1"><a href="mailto:<?= esc($order->email, 'attr'); ?>"><?= esc($order->email); ?></a></p>
                        <p class="mb-1"><?= esc((string) $order->phone); ?></p>
                        <p class="text-secondary mb-0"><?= esc(lang('Orders.fields.placed_at')); ?>: <?= esc($order->placed_at->toLocalizedString(lang('App.formats.dateTime'))); ?></p>
                        <p class="text-secondary mb-0"><?= esc(lang('Orders.fields.terms_version')); ?>: <?= esc($order->terms_version); ?></p>
                        <p class="text-secondary mb-0"><?= esc(lang('Orders.fields.locale')); ?>: <?= esc(strtoupper($order->locale)); ?></p>
                    </div>
                    <?php if ($order->contactIsEditable()): ?>
                        <div class="card-body border-top">
                            <?= $this->include('IgniterShop\Orders\Views\Admin\_contact_form'); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php foreach ($addresses as $title => $address): ?>
                    <?php if ($address !== null): ?>
                        <div class="card mt-3">
                            <div class="card-header"><h3 class="card-title"><?= esc($title); ?></h3></div>
                            <div class="card-body">
                                <address class="mb-0">
                                    <?php foreach (['name', 'company', 'street'] as $field): ?>
                                        <?php if (($address[$field] ?? '') !== ''): ?><?= esc($address[$field]); ?><br><?php endif; ?>
                                    <?php endforeach; ?>
                                    <?= esc(($address['zip'] ?? '') . ' ' . ($address['city'] ?? '')); ?><br>
                                    <?= esc(CountryNames::name((string) ($address['country_code'] ?? ''), $locale)); ?>
                                    <?php foreach (['company_id', 'tax_id', 'vat_id', 'phone'] as $field): ?>
                                        <?php if (($address[$field] ?? '') !== ''): ?><br><span class="text-secondary"><?= esc(lang('Orders.fields.' . $field)); ?>:</span> <?= esc($address[$field]); ?><?php endif; ?>
                                    <?php endforeach; ?>
                                </address>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($pickupPoint !== null): ?>
                    <div class="card mt-3" data-pickup-point>
                        <div class="card-header"><h3 class="card-title"><?= lang('Orders.fields.pickup_point'); ?></h3></div>
                        <div class="card-body">
                            <address class="mb-0">
                                <?= esc($pickupPoint->name); ?><br>
                                <?php if ($pickupPoint->street !== ''): ?><?= esc($pickupPoint->street); ?><br><?php endif; ?>
                                <?= esc($pickupPoint->zip . ' ' . $pickupPoint->city); ?><br>
                                <?= esc(CountryNames::name($pickupPoint->countryCode, $locale)); ?>
                                <br><span class="text-secondary"><?= lang('Orders.admin.pickupPointId'); ?>:</span> <?= esc($pickupPoint->carrier . ' ' . $pickupPoint->id); ?>
                            </address>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</div>
<?php // After a change through the actions card (HX-Trigger: order-changed) the rest of the detail is reloaded in place.?>
<div hidden hx-get="<?= url_to('admin-order-show', $order->id); ?>" hx-trigger="order-changed from:body" hx-target="#order-detail" hx-select="#order-detail" hx-swap="outerHTML" data-order-refresh></div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $contactErrors !== []); // shown above, so the layout adds no error toast ?>
