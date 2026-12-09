<?php
/**
 * @var string                                         $status
 * @var string                                         $q
 * @var string                                         $type
 * @var array<string, \IgniterShop\Inquiries\Contracts\InquiryTypeInterface> $types
 * @var list<\IgniterShop\Inquiries\Enums\InquiryStatus>  $statuses
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Inquiries.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row align-items-center">
            <div class="col"><h2 class="page-title"><?= lang('Inquiries.admin.title'); ?></h2></div>
            <?php if (auth()->user()?->can('admin.settings') === true): ?>
                <div class="col-auto"><a href="<?= url_to('admin-inquiry-settings'); ?>" class="btn"><?= icon('settings'); ?><?= lang('Inquiries.settings.title'); ?></a></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-inquiries'); ?>" class="row g-2"
                      hx-get="<?= url_to('admin-inquiries'); ?>" hx-target="#inquiries-table" hx-swap="outerHTML" hx-push-url="true"
                      hx-trigger="submit, change from:select, search from:input">
                    <div class="col-md-4">
                        <input type="search" name="q" value="<?= esc($q, 'attr'); ?>" class="form-control"
                               placeholder="<?= esc(lang('Inquiries.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Inquiries.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="type" class="form-select" aria-label="<?= esc(lang('Inquiries.fields.type'), 'attr'); ?>">
                            <option value=""><?= lang('Inquiries.admin.allTypes'); ?></option>
                            <?php foreach ($types as $key => $requestType) : ?>
                                <option value="<?= esc($key, 'attr'); ?>"<?= $key === $type ? ' selected' : ''; ?>><?= esc($requestType->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select" aria-label="<?= esc(lang('Inquiries.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Inquiries.admin.allStatuses'); ?></option>
                            <?php foreach ($statuses as $case) : ?>
                                <option value="<?= esc($case->value, 'attr'); ?>"<?= $case->value === $status ? ' selected' : ''; ?>><?= esc($case->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Inquiries.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?= $this->include('IgniterShop\Inquiries\Views\Admin\_table'); ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
