<?php

use IgniterShop\Invoices\Enums\InvoiceType;

/**
 * @var list<\IgniterShop\Invoices\Entities\Invoice> $invoices
 * @var int                                      $total
 * @var int                                      $page
 * @var int                                      $pageCount
 * @var array{type: string, q: string}           $filters
 * @var array<int, string>                       $orders  order id => number
 */
$pageUrl = static fn (int $number): string => url_to('admin-invoices') . '?' . http_build_query(array_filter(
    [...$filters, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Invoices.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Invoices.admin.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-invoices'); ?>" class="row g-2">
                    <div class="col-md-6">
                        <input type="search" name="q" value="<?= esc($filters['q'], 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Invoices.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Invoices.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-3">
                        <select name="type" class="form-select" aria-label="<?= esc(lang('Invoices.fields.type'), 'attr'); ?>">
                            <option value=""><?= lang('Invoices.admin.allTypes'); ?></option>
                            <?php foreach (InvoiceType::cases() as $type) : ?>
                                <option value="<?= esc($type->value, 'attr'); ?>"<?= $type->value === $filters['type'] ? ' selected' : ''; ?>><?= esc($type->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Invoices.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?php if ($invoices === []) : ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'file-invoice', 'title' => lang('Invoices.admin.empty'), 'filtered' => implode('', $filters) !== '', 'clearUrl' => url_to('admin-invoices')], ['saveData' => false]); ?>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Invoices.fields.number'); ?></th>
                            <th><?= lang('Invoices.fields.type'); ?></th>
                            <th><?= lang('Invoices.fields.issued_at'); ?></th>
                            <th><?= lang('Invoices.fields.order'); ?></th>
                            <th><?= lang('Invoices.fields.einvoice_status'); ?></th>
                            <th class="text-end"><?= lang('Invoices.fields.total'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($invoices as $invoice) : ?>
                            <tr>
                                <td><a href="<?= url_to('admin-invoice-show', $invoice->id); ?>"><?= esc($invoice->number); ?></a></td>
                                <td><?= esc($invoice->type()->label()); ?></td>
                                <td><?= esc($invoice->issued_at->toLocalizedString(lang('App.formats.dateTime'))); ?></td>
                                <td><a href="<?= url_to('admin-order-show', $invoice->order_id); ?>"><?= esc($orders[$invoice->order_id] ?? ''); ?></a></td>
                                <td><?= esc($invoice->einvoiceStatus()->label()); ?></td>
                                <td class="text-end"><?= esc(format_money($invoice->total_gross)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="card-footer d-flex align-items-center">
                <p class="m-0 text-secondary"><?= lang('Invoices.admin.total', [$total]); ?></p>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
