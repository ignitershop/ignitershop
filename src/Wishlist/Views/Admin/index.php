<?php

/**
 * Marketing › Wishlists: products ranked by how many lists hold them.
 *
 * @var int       $period
 * @var list<int> $periods
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Wishlist.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Wishlist.admin.title'); ?></h2>
                <div class="text-secondary mt-1"><?= lang('Wishlist.admin.intro'); ?></div>
            </div>
            <?php if (auth()->user()?->can('admin.settings') === true): ?>
                <div class="col-auto">
                    <a href="<?= url_to('admin-wishlist-settings'); ?>" class="btn"><?= icon('settings'); ?><?= lang('Wishlist.admin.settings.title'); ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-wishlist'); ?>" class="row g-2 align-items-center"
                      hx-get="<?= url_to('admin-wishlist'); ?>" hx-target="#wishlist-table" hx-swap="outerHTML" hx-push-url="true" hx-trigger="submit, change from:select">
                    <div class="col-auto">
                        <label class="form-label mb-0" for="wishlist-period"><?= lang('Wishlist.admin.period'); ?></label>
                    </div>
                    <div class="col-auto">
                        <select id="wishlist-period" name="period" class="form-select">
                            <?php foreach ($periods as $days): ?>
                                <option value="<?= $days; ?>"<?= $days === $period ? ' selected' : ''; ?>><?= $days === 0 ? lang('Wishlist.admin.allTime') : lang('Wishlist.admin.lastDays', [$days]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Wishlist.admin.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?= $this->include('IgniterShop\Wishlist\Views\Admin\_table'); ?>
        </div>
        <p class="text-secondary small mt-3"><?= lang('Wishlist.admin.reachableHint'); ?></p>
    </div>
</div>
<?= $this->endSection(); ?>
