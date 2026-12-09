<?php

/**
 * @var \IgniterShop\Orders\Entities\Order                $order
 * @var list<\IgniterShop\Invoices\Entities\Invoice>      $invoices
 * @var bool                                          $canIssue
 */
?>
<div class="card mt-3" data-order-invoices>
    <div class="card-header"><h3 class="card-title"><?= lang('Invoices.admin.title'); ?></h3></div>
    <?php if ($invoices !== []) : ?>
        <div class="list-group list-group-flush">
            <?php foreach ($invoices as $invoice) : ?>
                <div class="list-group-item d-flex align-items-center">
                    <a href="<?= url_to('admin-invoice-show', $invoice->id); ?>"><?= esc($invoice->type()->label() . ' ' . $invoice->number); ?></a>
                    <a href="<?= url_to('admin-invoice-pdf', $invoice->id); ?>" class="ms-auto" hx-boost="false" aria-label="<?= esc(lang('Invoices.admin.downloadPdf') . ': ' . $invoice->number, 'attr'); ?>"><?= lang('Invoices.admin.pdf'); ?></a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else : ?>
        <div class="card-body text-secondary"><?= lang('Invoices.admin.none'); ?></div>
    <?php endif; ?>
    <?php if ($canIssue) : ?>
        <form method="post" action="<?= url_to('admin-invoice-issue', $order->id); ?>" class="card-footer">
            <?= csrf_field(); ?>
            <button type="submit" class="btn"><?= lang('Invoices.admin.issueNow'); ?></button>
        </form>
    <?php endif; ?>
</div>
