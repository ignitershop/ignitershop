<?php

/**
 * @var \IgniterShop\Invoices\Entities\Invoice      $invoice
 * @var array<string, mixed>                    $data
 * @var \IgniterShop\Orders\Entities\Order|null     $order
 * @var \IgniterShop\Invoices\Entities\Invoice|null $references
 * @var \IgniterShop\Invoices\Entities\Invoice|null $creditNote
 * @var list<string>                            $cards      HTML of the cards packages add (Invoices::$detailCards)
 */
$totals = (array) ($data['totals'] ?? []);
$buyer  = (array) ($data['buyer'] ?? []);
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc($invoice->type()->label() . ' ' . $invoice->number); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-invoices'); ?>"><?= lang('Invoices.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc($invoice->type()->label() . ' ' . $invoice->number); ?></h2>
            </div>
            <div class="col-auto">
                <a href="<?= url_to('admin-invoice-pdf', $invoice->id); ?>" class="btn btn-primary" hx-boost="false"><?= icon('file-type-pdf'); ?><?= lang('Invoices.admin.downloadPdf'); ?></a>
                <?php if ($invoice->einvoice_required) : ?>
                    <a href="<?= url_to('admin-invoice-xml', $invoice->id); ?>" class="btn" hx-boost="false"><?= icon('file-code'); ?><?= lang('Invoices.admin.downloadXml'); ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-5"><?= lang('Invoices.fields.order'); ?></dt>
                            <dd class="col-7"><?php if ($order !== null) : ?><a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a><?php endif; ?></dd>
                            <?php if ($references !== null) : ?>
                                <dt class="col-5"><?= lang('Invoices.fields.references'); ?></dt>
                                <dd class="col-7"><a href="<?= url_to('admin-invoice-show', $references->id); ?>"><?= esc($references->number); ?></a></dd>
                            <?php endif; ?>
                            <?php if ($creditNote !== null) : ?>
                                <dt class="col-5"><?= lang('Invoices.type.credit_note'); ?></dt>
                                <dd class="col-7"><a href="<?= url_to('admin-invoice-show', $creditNote->id); ?>"><?= esc($creditNote->number); ?></a></dd>
                            <?php endif; ?>
                            <dt class="col-5"><?= lang('Invoices.fields.issued_at'); ?></dt>
                            <dd class="col-7"><?= esc($invoice->issued_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
                            <dt class="col-5"><?= lang('Invoices.fields.taxable_supply_date'); ?></dt>
                            <dd class="col-7"><?= esc(format_date($invoice->taxable_supply_date)); ?></dd>
                            <dt class="col-5"><?= lang('Invoices.fields.due_date'); ?></dt>
                            <dd class="col-7"><?= esc(format_date($invoice->due_date)); ?></dd>
                            <dt class="col-5"><?= lang('Invoices.fields.buyer'); ?></dt>
                            <dd class="col-7"><?= esc(trim((string) ($buyer['company'] ?? '') . ' ' . (string) ($buyer['name'] ?? ''))); ?></dd>
                            <dt class="col-5"><?= lang('Invoices.fields.vat_payer'); ?></dt>
                            <dd class="col-7"><?= lang($invoice->sellerIsVatPayer() ? 'Invoices.admin.yes' : 'Invoices.admin.no'); ?></dd>
                            <dt class="col-5"><?= lang('Invoices.fields.einvoice_status'); ?></dt>
                            <dd class="col-7"><?= esc($invoice->einvoiceStatus()->label()); ?><?php if ($invoice->einvoice_reference !== null) : ?> (<?= esc($invoice->einvoice_reference); ?>)<?php endif; ?></dd>
                            <?php if (($data['reason'] ?? null) !== null) : ?>
                                <dt class="col-5"><?= lang('Invoices.fields.reason'); ?></dt>
                                <dd class="col-7"><?= esc((string) $data['reason']); ?></dd>
                            <?php endif; ?>
                            <dt class="col-5"><?= lang('Invoices.fields.total'); ?></dt>
                            <dd class="col-7"><strong><?= esc(format_money((int) ($totals['gross'] ?? 0))); ?></strong></dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <?php if (! $invoice->isCreditNote() && $creditNote === null) : ?>
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><?= lang('Invoices.admin.creditNote'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-invoice-credit-note', $invoice->id); ?>" class="card-body">
                            <?= csrf_field(); ?>
                            <p class="text-secondary"><?= lang('Invoices.admin.creditNoteHelp'); ?></p>
                            <div class="mb-2">
                                <input type="text" name="reason" maxlength="500" class="form-control" placeholder="<?= esc(lang('Invoices.fields.reason'), 'attr'); ?>" aria-label="<?= esc(lang('Invoices.fields.reason'), 'attr'); ?>">
                            </div>
                            <button type="submit" class="btn btn-danger"><?= lang('Invoices.admin.issueCreditNote'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>
                <?php foreach ($cards as $card) : ?>
                    <?= $card; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
