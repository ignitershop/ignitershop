<?php

use IgniterShop\Core\Libraries\CountryNames;

/**
 * Packing slips, one sheet per order: seller, where the parcel goes, the
 * lines with SKU, variant and quantity (no prices) and the customer's note.
 *
 * @var list<\IgniterShop\Orders\Entities\Order>             $orders
 * @var array<int, list<\IgniterShop\Orders\Entities\OrderItem>> $items  by order id
 * @var array<string, string|null>                        $seller SellerSettings::all()
 */
$locale      = service('request')->getLocale();
$sellerLines = array_values(array_filter([
    (string) ($seller['street'] ?? ''),
    trim(($seller['zip'] ?? '') . ' ' . ($seller['city'] ?? '')),
    CountryNames::name((string) ($seller['countryCode'] ?? ''), $locale),
], static fn (string $line): bool => $line !== ''));
?>
<?= $this->extend('IgniterShop\Orders\Views\Admin\print\layout'); ?>

<?= $this->section('title'); ?><?= lang('Orders.print.packingSlips'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<?php foreach ($orders as $order): ?>
    <?php
    $address = $order->shipping_address ?? $order->billing_address;
    $point   = $order->pickupPoint();
    ?>
    <section class="print-sheet" data-packing-slip="<?= esc($order->number, 'attr'); ?>">
        <header class="print-header">
            <div>
                <h1 class="print-title"><?= lang('Orders.print.packingSlip'); ?></h1>
                <p class="print-meta"><?= esc(lang('Orders.admin.order', [$order->number])); ?> · <?= esc($order->placed_at->toLocalizedString(lang('App.formats.date'))); ?></p>
            </div>
            <div class="print-seller">
                <strong><?= esc((string) ($seller['companyName'] ?? '')); ?></strong>
                <?php foreach ($sellerLines as $line): ?><br><?= esc($line); ?><?php endforeach; ?>
                <?php if (($seller['companyId'] ?? '') !== ''): ?><br><?= esc(lang('Orders.fields.company_id')); ?>: <?= esc((string) $seller['companyId']); ?><?php endif; ?>
                <?php if (($seller['email'] ?? '') !== ''): ?><br><?= esc((string) $seller['email']); ?><?php endif; ?>
                <?php if (($seller['phone'] ?? '') !== ''): ?><br><?= esc((string) $seller['phone']); ?><?php endif; ?>
            </div>
        </header>

        <div class="print-columns">
            <div>
                <h2 class="print-subtitle"><?= lang('Orders.print.shipTo'); ?></h2>
                <address>
                    <?php foreach (['name', 'company'] as $field): ?>
                        <?php if (($address[$field] ?? '') !== ''): ?><?= esc($address[$field]); ?><br><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($point !== null): ?>
                        <?= esc($point->name); ?><br>
                        <?php if ($point->street !== ''): ?><?= esc($point->street); ?><br><?php endif; ?>
                        <?= esc($point->zip . ' ' . $point->city); ?><br>
                        <?= esc(CountryNames::name($point->countryCode, $locale)); ?>
                    <?php else: ?>
                        <?php if (($address['street'] ?? '') !== ''): ?><?= esc($address['street']); ?><br><?php endif; ?>
                        <?= esc(($address['zip'] ?? '') . ' ' . ($address['city'] ?? '')); ?><br>
                        <?= esc(CountryNames::name((string) ($address['country_code'] ?? ''), $locale)); ?>
                    <?php endif; ?>
                    <?php if ((string) $order->phone !== ''): ?><br><?= esc((string) $order->phone); ?><?php endif; ?>
                </address>
            </div>
            <div>
                <h2 class="print-subtitle"><?= lang('Orders.fields.shipping'); ?></h2>
                <p><?= esc($order->shipping_method_name); ?></p>
                <h2 class="print-subtitle"><?= lang('Orders.fields.payment_method'); ?></h2>
                <p><?= esc($order->payment_method_name); ?></p>
            </div>
        </div>

        <table class="print-table">
            <thead>
            <tr>
                <th><?= lang('Orders.fields.product'); ?></th>
                <th><?= lang('Orders.fields.sku'); ?></th>
                <th class="print-number"><?= lang('Orders.fields.quantity'); ?></th>
                <th class="print-check"><span class="print-visually-hidden"><?= lang('Orders.print.packed'); ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items[$order->id] ?? [] as $item): ?>
                <tr>
                    <td>
                        <?= esc($item->name); ?>
                        <?php if ($item->variant_label !== null): ?><div class="print-muted"><?= esc($item->variant_label); ?></div><?php endif; ?>
                        <?php if ($item->personalization !== null): ?><div data-personalization><strong><?= lang('Orders.fields.personalization'); ?>:</strong><br><?= nl2br(esc($item->personalization)); ?></div><?php endif; ?>
                        <?php if ($item->is_made_to_measure): ?><div class="print-muted"><?= lang('Orders.fields.made_to_measure'); ?></div><?php endif; ?>
                    </td>
                    <td><?= esc($item->sku); ?></td>
                    <td class="print-number"><?= esc((string) $item->quantity); ?></td>
                    <td class="print-check"><span class="print-box"></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($order->note !== null && $order->note !== ''): ?>
            <h2 class="print-subtitle"><?= lang('Orders.print.customerNote'); ?></h2>
            <p class="print-note"><?= nl2br(esc($order->note)); ?></p>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?= $this->endSection(); ?>
