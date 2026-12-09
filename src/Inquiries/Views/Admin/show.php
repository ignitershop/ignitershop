<?php
/**
 * @var \IgniterShop\Inquiries\Entities\Inquiry  $inquiry
 * @var \IgniterShop\Orders\Entities\Order|null  $order
 * @var array<int, string>                   $taxClasses
 * @var array<string, string>                $form
 * @var \IgniterShop\Inquiries\Config\Inquiries  $config
 * @var array<string, string>                $errors
 */
$status  = $inquiry->status();
$until   = $inquiry->validUntilTime();
$details = $inquiry->detailRows(); // prominent ones (a text to print) above the list
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Inquiries.admin.inquiry', [$inquiry->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-inquiries'); ?>"><?= lang('Inquiries.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc(lang('Inquiries.admin.inquiry', [$inquiry->number])); ?></h2>
            </div>
            <div class="col-auto">
                <span class="badge <?= esc($inquiry->type()->badge(), 'attr'); ?>" data-inquiry-type><?= esc($inquiry->type()->label()); ?></span>
                <span class="badge <?= esc($status->badge(), 'attr'); ?>" data-inquiry-status><?= esc($status->label()); ?></span>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php foreach ($errors as $error) : ?>
            <div class="alert alert-danger" role="alert"><?= esc($error); ?></div>
        <?php endforeach; ?>

        <div class="row row-cards">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><?= lang('Inquiries.admin.request'); ?></h3></div>
                    <div class="card-body">
                        <?php foreach ($details as $detail) : ?>
                            <?php if ($detail->prominent) : ?>
                                <div class="mb-3 p-3 border border-2 border-primary rounded bg-primary-lt" data-inquiry-detail="<?= esc($detail->key, 'attr'); ?>">
                                    <div class="text-secondary small mb-1"><?= esc($detail->label); ?></div>
                                    <div class="fs-2 fw-bold font-monospace text-break"><?= nl2br(esc($detail->value)); ?></div>
                                    <?php if ($detail->hint !== null) : ?>
                                        <div class="text-secondary small mt-1"><?= esc($detail->hint); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <dl class="row mb-0">
                            <dt class="col-4"><?= lang('Inquiries.fields.product'); ?></dt>
                            <dd class="col-8">
                                <?php if ($inquiry->product_id !== null) : ?>
                                    <a href="<?= url_to('admin-catalog-product-edit', $inquiry->product_id); ?>"><?= esc((string) $inquiry->product_name); ?></a>
                                <?php else : ?>
                                    <?= esc($inquiry->product_name ?? lang('Inquiries.admin.general')); ?>
                                <?php endif; ?>
                            </dd>
                            <?php if ($inquiry->variant_label !== null) : ?>
                                <dt class="col-4"><?= esc($inquiry->text('fields.variant')); ?></dt>
                                <dd class="col-8"><?= esc($inquiry->variant_label); ?></dd>
                            <?php endif; ?>
                            <?php foreach ($details as $detail) : ?>
                                <?php if (! $detail->prominent) : ?>
                                    <dt class="col-4"><?= esc($detail->label); ?></dt>
                                    <dd class="col-8" data-inquiry-detail="<?= esc($detail->key, 'attr'); ?>"><?= nl2br(esc($detail->value)); ?></dd>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <dt class="col-4"><?= lang('Inquiries.fields.quantity'); ?></dt>
                            <dd class="col-8"><?= esc((string) $inquiry->quantity); ?></dd>
                            <dt class="col-4"><?= esc($inquiry->text('fields.note')); ?></dt>
                            <dd class="col-8"><?= nl2br(esc((string) ($inquiry->note ?? '—'))); ?></dd>
                            <dt class="col-4"><?= lang('Inquiries.fields.submittedAt'); ?></dt>
                            <dd class="col-8"><?= esc($inquiry->submitted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
                        </dl>
                    </div>
                </div>

                <?php if ($inquiry->photoPaths() !== []) : ?>
                    <div class="card mt-3">
                        <div class="card-header"><h3 class="card-title"><?= esc($inquiry->text('fields.photos')); ?></h3></div>
                        <div class="card-body">
                            <div class="row g-2">
                                <?php foreach (array_keys($inquiry->photoPaths()) as $index) : ?>
                                    <div class="col-sm-4">
                                        <a href="<?= url_to('admin-inquiry-photo', $inquiry->id, $index); ?>" hx-boost="false" data-lightbox="inquiry" data-caption="<?= esc(lang('Inquiries.admin.photo', [$index + 1]), 'attr'); ?>">
                                            <img src="<?= url_to('admin-inquiry-photo', $inquiry->id, $index); ?>" alt="<?= esc(lang('Inquiries.admin.photo', [$index + 1]), 'attr'); ?>" class="img-fluid rounded" data-inquiry-photo>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Inquiries.admin.quote'); ?></h3></div>
                    <div class="card-body">
                        <?php if ($inquiry->hasQuote()) : ?>
                            <dl class="row mb-0" data-current-quote>
                                <dt class="col-4"><?= lang('Inquiries.quote.unitPrice'); ?></dt>
                                <dd class="col-8"><?= esc(format_money((int) $inquiry->price_gross)); ?> <span class="text-secondary"><?= esc(lang('Inquiries.admin.totalFor', [$inquiry->quantity, format_money($inquiry->totalGross())])); ?></span></dd>
                                <dt class="col-4"><?= lang('Inquiries.quote.productionTime'); ?></dt>
                                <dd class="col-8"><?= esc(lang('Inquiries.quote.productionDays', [(int) $inquiry->production_days])); ?></dd>
                                <dt class="col-4"><?= lang('Inquiries.fields.validUntil'); ?></dt>
                                <dd class="col-8"><?= esc($until !== null ? $until->toLocalizedString(lang('App.formats.date')) : ''); ?></dd>
                                <dt class="col-4"><?= lang('Inquiries.fields.revision'); ?></dt>
                                <dd class="col-8"><?= esc((string) $inquiry->quote_revision); ?><?php if ($inquiry->quoted_at !== null) : ?> · <?= esc($inquiry->quoted_at->toLocalizedString(lang('App.formats.dateTime'))); ?><?php endif; ?></dd>
                                <?php if ($inquiry->accepted_at !== null) : ?>
                                    <dt class="col-4"><?= lang('Inquiries.fields.acceptedAt'); ?></dt>
                                    <dd class="col-8"><?= esc($inquiry->accepted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
                                <?php endif; ?>
                                <?php if ($order !== null) : ?>
                                    <dt class="col-4"><?= lang('Inquiries.fields.order'); ?></dt>
                                    <dd class="col-8"><a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc(lang('Inquiries.admin.ordered', [$order->number])); ?></a></dd>
                                <?php endif; ?>
                            </dl>
                        <?php else : ?>
                            <p class="text-secondary mb-0"><?= lang('Inquiries.admin.noQuote'); ?></p>
                        <?php endif; ?>
                        <?php if ($inquiry->decline_message !== null) : ?>
                            <p class="mt-2 mb-0"><strong><?= lang('Inquiries.fields.declineMessage'); ?>:</strong> <?= nl2br(esc($inquiry->decline_message)); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <?php if ($status->canQuote() && ! $inquiry->isOrdered()) : ?>
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><?= lang($inquiry->hasQuote() ? 'Inquiries.admin.reviseQuote' : 'Inquiries.admin.sendQuote'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-inquiry-quote', $inquiry->id); ?>" class="card-body" data-quote-form>
                            <?= csrf_field(); ?>
                            <div class="mb-2">
                                <label class="form-label" for="quote-price"><?= lang('Inquiries.fields.price'); ?> (<?= esc(currency_symbol()); ?>)</label>
                                <input type="text" inputmode="decimal" id="quote-price" name="price" required maxlength="20" class="form-control" value="<?= esc($form['price'], 'attr'); ?>" placeholder="<?= esc(lang('Inquiries.placeholders.price'), 'attr'); ?>">
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="quote-tax-class"><?= lang('Inquiries.fields.taxClass'); ?></label>
                                <select id="quote-tax-class" name="tax_class_id" class="form-select" required>
                                    <?php foreach ($taxClasses as $id => $label) : ?>
                                        <option value="<?= esc((string) $id, 'attr'); ?>"<?= $form['tax_class_id'] === (string) $id ? ' selected' : ''; ?>><?= esc($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label" for="quote-days"><?= lang('Inquiries.fields.productionDays'); ?></label>
                                    <input type="number" id="quote-days" name="production_days" min="1" max="<?= esc((string) $config->maxProductionDays, 'attr'); ?>" required class="form-control" value="<?= esc($form['production_days'], 'attr'); ?>" placeholder="<?= esc(lang('Inquiries.placeholders.production_days'), 'attr'); ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="quote-valid-until"><?= lang('Inquiries.fields.validUntil'); ?></label>
                                    <input type="date" id="quote-valid-until" name="valid_until" required class="form-control" value="<?= esc($form['valid_until'], 'attr'); ?>">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="quote-message"><?= lang('Inquiries.fields.quoteMessage'); ?></label>
                                <textarea id="quote-message" name="quote_message" aria-describedby="quote-message-hint" rows="4" maxlength="5000" class="form-control" placeholder="<?= esc(lang('Inquiries.placeholders.quote_message'), 'attr'); ?>"><?= esc($form['quote_message']); ?></textarea>
                            </div>
                            <p class="form-hint" id="quote-message-hint"><?= lang('Inquiries.admin.quoteHint'); ?></p>
                            <button type="submit" class="btn btn-primary"><?= lang($inquiry->hasQuote() ? 'Inquiries.admin.reviseQuote' : 'Inquiries.admin.sendQuote'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($status->canDecline() && ! $inquiry->isOrdered()) : ?>
                    <div class="card mt-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Inquiries.admin.decline'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-inquiry-decline', $inquiry->id); ?>" class="card-body" data-decline-form
                              hx-confirm="<?= esc(lang('Inquiries.admin.declineConfirm'), 'attr'); ?>" data-confirm-label="<?= esc(lang('Inquiries.admin.declineConfirmLabel'), 'attr'); ?>">
                            <?= csrf_field(); ?>
                            <div class="mb-2">
                                <label class="form-label" for="decline-message"><?= lang('Inquiries.fields.declineMessage'); ?></label>
                                <textarea id="decline-message" name="decline_message" aria-describedby="decline-message-hint" rows="3" maxlength="5000" class="form-control" placeholder="<?= esc(lang('Inquiries.placeholders.decline_message'), 'attr'); ?>"></textarea>
                                <p class="form-hint" id="decline-message-hint"><?= lang('Inquiries.admin.declineHint'); ?></p>
                            </div>
                            <button type="submit" class="btn btn-outline-danger"><?= lang('Inquiries.admin.decline'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Inquiries.fields.customer'); ?></h3></div>
                    <div class="card-body">
                        <p class="mb-1"><?= esc($inquiry->name); ?></p>
                        <p class="mb-1"><a href="mailto:<?= esc($inquiry->email, 'attr'); ?>"><?= esc($inquiry->email); ?></a></p>
                        <?php if ($inquiry->phone !== null) : ?>
                            <p class="mb-1"><?= esc($inquiry->phone); ?></p>
                        <?php endif; ?>
                        <p class="text-secondary mb-0"><?= lang('Inquiries.fields.ipAddress'); ?>: <?= esc((string) $inquiry->ip_address); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
