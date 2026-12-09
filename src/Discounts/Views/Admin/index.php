<?php

use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Enums\DiscountType;

/**
 * @var string      $q
 * @var string      $status
 * @var string      $type
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Discounts.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Discounts.admin.title'); ?></h2>
            </div>
            <div class="col-auto">
                <a href="<?= url_to('admin-discount-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Discounts.admin.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-discounts'); ?>" class="row g-2"
                      hx-get="<?= url_to('admin-discounts'); ?>" hx-target="#discounts-table" hx-swap="outerHTML" hx-push-url="true"
                      hx-trigger="submit, change from:select, search from:input, keyup changed delay:400ms from:input">
                    <div class="col-md-5">
                        <input type="search" name="q" value="<?= esc($q, 'attr'); ?>" class="form-control" maxlength="100"
                               placeholder="<?= esc(lang('Discounts.admin.searchPlaceholder'), 'attr'); ?>"
                               aria-label="<?= esc(lang('Discounts.admin.searchPlaceholder'), 'attr'); ?>">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select" aria-label="<?= esc(lang('Discounts.admin.fields.status'), 'attr'); ?>">
                            <option value=""><?= lang('Discounts.admin.allStatuses'); ?></option>
                            <?php foreach (Discount::STATUSES as $case) : ?>
                                <option value="<?= esc($case, 'attr'); ?>"<?= $case === $status ? ' selected' : ''; ?>><?= lang('Discounts.admin.statuses.' . $case); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="type" class="form-select" aria-label="<?= esc(lang('Discounts.admin.fields.type'), 'attr'); ?>">
                            <option value=""><?= lang('Discounts.admin.allTypes'); ?></option>
                            <?php foreach (DiscountType::cases() as $case) : ?>
                                <option value="<?= esc($case->value, 'attr'); ?>"<?= $case->value === $type ? ' selected' : ''; ?>><?= esc($case->label()); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Discounts.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?= $this->include('IgniterShop\Discounts\Views\Admin\_table'); ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
