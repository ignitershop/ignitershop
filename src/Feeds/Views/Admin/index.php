<?php

/**
 * @var list<array{id: string, name: string, enabled: bool, url: string, protected: bool, run: \IgniterShop\Feeds\Data\FeedRun|null}> $feeds
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Feeds.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Feeds.admin.title'); ?></h2>
                <div class="text-secondary mt-1"><?= lang('Feeds.admin.intro'); ?></div>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($feeds === []) : ?>
                <div class="empty">
                    <div class="empty-icon"><?= icon('rss'); ?></div>
                    <p class="empty-title"><?= lang('Feeds.admin.empty'); ?></p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Feeds.admin.feed'); ?></th>
                            <th><?= lang('Feeds.admin.url'); ?></th>
                            <th><?= lang('Feeds.admin.generated'); ?></th>
                            <th class="text-end"><?= lang('Feeds.admin.items'); ?></th>
                            <th class="text-end"><?= lang('Feeds.admin.skipped'); ?></th>
                            <th class="w-1"><span class="visually-hidden"><?= lang('App.admin.actions'); ?></span></th>
                        </tr>
                        </thead>
                        <?php foreach ($feeds as $feed) : ?>
                            <?= $this->setData(['feed' => $feed])->include('IgniterShop\Feeds\Views\Admin\_feed'); ?>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
