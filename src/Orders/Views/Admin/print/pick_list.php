<?php

/**
 * Pick list: the lines of the checked orders added up by SKU.
 *
 * @var list<\IgniterShop\Orders\Entities\Order>                                                               $orders
 * @var list<array{sku: string, name: string, variant: string|null, quantity: int, orders: list<string>}> $rows
 * @var int                                                                                                $pieces
 */
?>
<?= $this->extend('IgniterShop\Orders\Views\Admin\print\layout'); ?>

<?= $this->section('title'); ?><?= lang('Orders.print.pickList'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<section class="print-sheet" data-pick-list>
    <header class="print-header">
        <div>
            <h1 class="print-title"><?= lang('Orders.print.pickList'); ?></h1>
            <p class="print-meta"><?= lang('Orders.print.pickListSummary', [count($orders), $pieces]); ?></p>
        </div>
        <div class="print-meta"><?= esc(\CodeIgniter\I18n\Time::now()->toLocalizedString(lang('App.formats.dateTime'))); ?></div>
    </header>

    <table class="print-table">
        <thead>
        <tr>
            <th class="print-check"><span class="print-visually-hidden"><?= lang('Orders.print.picked'); ?></span></th>
            <th><?= lang('Orders.fields.sku'); ?></th>
            <th><?= lang('Orders.fields.product'); ?></th>
            <th class="print-number"><?= lang('Orders.fields.quantity'); ?></th>
            <th><?= lang('Orders.print.orders'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr data-pick-sku="<?= esc($row['sku'], 'attr'); ?>">
                <td class="print-check"><span class="print-box"></span></td>
                <td><?= esc($row['sku']); ?></td>
                <td><?= esc($row['name']); ?><?php if ($row['variant'] !== null): ?><div class="print-muted"><?= esc($row['variant']); ?></div><?php endif; ?></td>
                <td class="print-number" data-pick-quantity><?= esc((string) $row['quantity']); ?></td>
                <td class="print-muted"><?= esc(implode(', ', $row['orders'])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?= $this->endSection(); ?>
