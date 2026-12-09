<?php

/**
 * Marketing › Reviews.
 *
 * @var list<IgniterShop\Reviews\Entities\Review> $reviews with product_name
 * @var int                                   $total
 * @var string                                $status    a ReviewStatus value or "all"
 * @var int                                   $page
 * @var int                                   $pageCount
 * @var int                                   $pending
 * @var array<int, list<array{thumb: string, thumbWidth: int, thumbHeight: int, full: string}>> $photos review id => photos
 */
$tabs = ['pending' => lang('Reviews.status.pending'), 'approved' => lang('Reviews.status.approved'), 'rejected' => lang('Reviews.status.rejected'), 'all' => lang('Reviews.admin.all')];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Reviews.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Reviews.admin.title'); ?></h2>
                <?php if ($pending > 0): ?>
                    <div class="text-secondary mt-1"><?= esc(lang('Reviews.admin.pendingNotice', [$pending])); ?></div>
                <?php endif; ?>
            </div>
            <?php if (auth()->user()?->can('admin.settings') === true): ?>
                <div class="col-auto">
                    <a href="<?= url_to('admin-review-settings'); ?>" class="btn"><?= icon('settings'); ?><?= lang('Reviews.admin.settings'); ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs">
                    <?php foreach ($tabs as $key => $label): ?>
                        <li class="nav-item">
                            <a href="<?= url_to('admin-reviews') . '?status=' . $key; ?>" class="nav-link<?= $status === $key ? ' active' : ''; ?>"<?= $status === $key ? ' aria-current="page"' : ''; ?>><?= esc($label); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php if ($reviews === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'star', 'title' => lang('Reviews.admin.empty')], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="list-group list-group-flush" data-review-list>
                    <?php foreach ($reviews as $review): ?>
                        <?= view('IgniterShop\Reviews\Views\Admin\_row', ['review' => $review, 'photos' => $photos[(int) $review->id] ?? []], ['saveData' => false]); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($pageCount > 1): ?>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-sm" href="<?= url_to('admin-reviews') . '?status=' . $status . '&page=' . ($page - 1); ?>"><?= icon('chevron-left'); ?></a>
                    <?php endif; ?>
                    <span class="align-self-center text-secondary"><?= $page; ?> / <?= $pageCount; ?></span>
                    <?php if ($page < $pageCount): ?>
                        <a class="btn btn-sm" href="<?= url_to('admin-reviews') . '?status=' . $status . '&page=' . ($page + 1); ?>"><?= icon('chevron-right'); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
