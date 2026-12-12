<?php

/**
 * The shipment card of the admin order detail, for any carrier
 * (IgniterShop\Orders\Cells\ShipmentCard).
 *
 * @var \IgniterShop\Orders\Entities\Order              $order
 * @var \IgniterShop\Orders\Entities\OrderShipment|null $shipment
 * @var string                                      $carrier      name of the carrier
 * @var bool                                        $configured   the carrier's credentials are set
 * @var bool                                        $canCreate    the order may get a shipment
 * @var bool                                        $sent         shipped or completed, without a tracking number
 * @var bool                                        $manualNumber the staff type the tracking number
 * @var bool                                        $canLabel
 * @var bool                                        $canSync
 */
?>
<div class="card mt-3" data-shipment>
    <div class="card-header">
        <h3 class="card-title"><?= lang('Orders.shipments.card'); ?> <span class="card-subtitle"><?= esc($carrier); ?></span></h3>
        <div class="card-actions"><a href="<?= url_to('admin-shipments'); ?>"><?= lang('Orders.shipments.listLink'); ?></a></div>
    </div>
    <div class="card-body">
        <?php if ($shipment !== null): ?>
            <dl class="row mb-3">
                <dt class="col-5"><?= lang('Orders.shipments.fields.number'); ?></dt>
                <dd class="col-7">
                    <?php if ($shipment->tracking_url !== null): ?>
                        <a href="<?= esc($shipment->tracking_url, 'attr'); ?>" target="_blank" rel="noopener noreferrer" class="font-monospace"><?= esc($shipment->displayNumber()); ?></a>
                    <?php else: ?>
                        <span class="font-monospace"><?= esc($shipment->displayNumber()); ?></span>
                    <?php endif; ?>
                </dd>
                <dt class="col-5"><?= lang('Orders.shipments.fields.status'); ?></dt>
                <dd class="col-7" data-shipment-status>
                    <?= esc($shipment->statusText()); ?>
                    <?php if ($shipment->status_at !== null): ?>
                        <span class="text-secondary d-block small"><?= esc($shipment->status_at->toLocalizedString(lang('App.formats.dateTime'))); ?></span>
                    <?php endif; ?>
                </dd>
                <dt class="col-5"><?= lang('Orders.shipments.fields.cod'); ?></dt>
                <dd class="col-7"><?= esc($shipment->cod_gross > 0 ? format_money($shipment->cod_gross) : lang('Orders.shipments.noCod')); ?></dd>
                <?php if ($shipment->weight_g > 0): ?>
                    <dt class="col-5"><?= lang('Orders.shipments.fields.weight'); ?></dt>
                    <dd class="col-7"><?= esc(lang('Orders.shipments.weightValue', [number_format($shipment->weight_g / 1000, 3, ',', ' ')])); ?></dd>
                <?php endif; ?>
            </dl>
            <?php if ($canLabel || $canSync): ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($canLabel): ?>
                        <a href="<?= url_to('admin-shipment-label', $order->id); ?>" class="btn" hx-boost="false"><?= lang('Orders.shipments.label'); ?></a>
                    <?php endif; ?>
                    <?php if ($canSync): ?>
                        <form method="post" action="<?= url_to('admin-shipment-sync', $order->id); ?>">
                            <?= csrf_field(); ?>
                            <button type="submit" class="btn"><?= lang('Orders.shipments.sync'); ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php elseif (! $configured): ?>
            <p class="text-secondary mb-0"><?= esc(lang('Shipping.carriers.notConfigured', [$carrier])); ?></p>
        <?php elseif ($canCreate && $manualNumber): ?>
            <p class="text-secondary mb-0" data-shipment-manual-hint><?= lang($sent ? 'Orders.shipments.manualHintSent' : 'Orders.shipments.manualHint'); ?></p>
            <?php if ($order->tracking_number !== null): ?>
                <p class="mt-2 mb-0"><span class="text-secondary"><?= lang('Orders.fields.tracking_number'); ?>:</span> <span class="font-monospace"><?= esc($order->tracking_number); ?></span></p>
            <?php endif; ?>
        <?php elseif ($canCreate): ?>
            <p class="text-secondary"><?= lang('Orders.shipments.createHint'); ?></p>
            <form method="post" action="<?= url_to('admin-shipment-create', $order->id); ?>">
                <?= csrf_field(); ?>
                <button type="submit" class="btn"><?= esc(lang('Orders.shipments.create', [$carrier])); ?></button>
            </form>
        <?php else: ?>
            <p class="text-secondary mb-0"><?= lang('Orders.shipments.cancelled'); ?></p>
        <?php endif; ?>
    </div>
</div>
