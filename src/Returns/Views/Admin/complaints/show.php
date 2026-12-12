<?php
/**
 * @var \IgniterShop\Returns\Entities\Complaint          $complaint
 * @var list<\IgniterShop\Returns\Entities\ComplaintPhoto> $photos
 * @var \IgniterShop\Orders\Entities\Order               $order
 * @var list<\IgniterShop\Returns\Enums\ComplaintStatus> $next
 * @var array{payment: \IgniterShop\Orders\Entities\PaymentTransaction, refundable: int, suggested: int}|null $refund
 * @var string $refundUrl
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Returns.admin.complaint', [$complaint->number])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-complaints'); ?>"><?= lang('Returns.admin.complaints'); ?></a></div>
                <h2 class="page-title"><?= esc(lang('Returns.admin.complaint', [$complaint->number])); ?></h2>
            </div>
            <div class="col-auto">
                <span class="badge <?= esc($complaint->status()->badge(), 'attr'); ?>" data-complaint-status><?= esc($complaint->status()->label()); ?></span>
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
                            <dt class="col-4"><?= lang('Returns.fields.item'); ?></dt>
                            <dd class="col-8"><?= esc($complaint->item_name); ?><?php if ($complaint->variant_label !== null) : ?> (<?= esc($complaint->variant_label); ?>)<?php endif; ?> <code><?= esc($complaint->sku); ?></code></dd>
                            <dt class="col-4"><?= lang('Returns.fields.description'); ?></dt>
                            <dd class="col-8"><?= nl2br(esc($complaint->description)); ?></dd>
                            <dt class="col-4"><?= lang('Returns.fields.desiredResolution'); ?></dt>
                            <dd class="col-8"><?= esc($complaint->desiredResolution()->label()); ?></dd>
                            <dt class="col-4"><?= lang('Returns.fields.submittedAt'); ?></dt>
                            <dd class="col-8"><?= esc($complaint->submitted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
                            <dt class="col-4"><?= lang('Returns.fields.dueAt'); ?></dt>
                            <dd class="col-8<?= $complaint->isOverdue() ? ' text-danger' : ''; ?>"><?= esc($complaint->due_at->toLocalizedString(lang('App.formats.date'))); ?></dd>
                            <?php if ($complaint->resolved_at !== null) : ?>
                                <dt class="col-4"><?= lang('Returns.fields.resolvedAt'); ?></dt>
                                <dd class="col-8"><?= esc($complaint->resolved_at->toLocalizedString(lang('App.formats.dateTime'))); ?></dd>
                            <?php endif; ?>
                            <dt class="col-4"><?= lang('Returns.fields.resolution'); ?></dt>
                            <dd class="col-8"><?= nl2br(esc((string) ($complaint->resolution ?? '—'))); ?></dd>
                        </dl>
                    </div>
                </div>
                <?php if ($photos !== []) : ?>
                    <div class="card mt-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Returns.fields.photos'); ?></h3></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <?php foreach ($photos as $index => $photo) : ?>
                                    <?php
                                    $caption = lang('Returns.fields.photo') . ' ' . ($index + 1) . '/' . count($photos);
                                    // id 0: a photo only in the old complaints.photo_path column
                                    $url = $photo->id === 0 ? url_to('admin-complaint-photo', $complaint->id) : url_to('admin-complaint-photo-file', $complaint->id, $photo->id);
                                    ?>
                                    <div class="col-sm-6"><a href="<?= $url; ?>" hx-boost="false" data-lightbox="complaint" data-caption="<?= esc($caption, 'attr'); ?>" class="d-inline-block"><img src="<?= $url; ?>" alt="<?= esc($caption, 'attr'); ?>" class="img-fluid" data-complaint-photo></a></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-lg-4">
                <?php if ($next !== []) : ?>
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><?= lang('Returns.admin.changeStatus'); ?></h3></div>
                        <form method="post" action="<?= url_to('admin-complaint-status', $complaint->id); ?>" class="card-body">
                            <?= csrf_field(); ?>
                            <div class="mb-2">
                                <label class="form-label" for="complaint-status"><?= lang('Returns.fields.status'); ?></label>
                                <select id="complaint-status" name="status" class="form-select">
                                    <?php foreach ($next as $case) : ?>
                                        <option value="<?= esc($case->value, 'attr'); ?>"><?= esc($case->label()); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="complaint-resolution"><?= lang('Returns.fields.resolution'); ?></label>
                                <textarea id="complaint-resolution" name="resolution" rows="4" maxlength="2000" class="form-control" aria-describedby="complaint-resolution-hint"></textarea>
                                <p class="form-hint" id="complaint-resolution-hint"><?= lang('Returns.admin.resolutionHint'); ?></p>
                            </div>
                            <button type="submit" class="btn btn-primary"><?= lang('Returns.admin.save'); ?></button>
                        </form>
                    </div>
                <?php endif; ?>

                <?= $this->include('IgniterShop\Returns\Views\Admin\_refund'); ?>

                <div class="card mt-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Returns.fields.customer'); ?></h3></div>
                    <div class="card-body">
                        <p class="mb-1"><?= esc($complaint->name); ?></p>
                        <p class="mb-1"><a href="mailto:<?= esc($complaint->email, 'attr'); ?>"><?= esc($complaint->email); ?></a></p>
                        <p class="text-secondary mb-0"><?= lang('Returns.fields.order'); ?>: <a href="<?= url_to('admin-order-show', $order->id); ?>"><?= esc($order->number); ?></a></p>
                        <p class="text-secondary mb-0"><?= lang('Returns.fields.ipAddress'); ?>: <?= esc((string) $complaint->ip_address); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
