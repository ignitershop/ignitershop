<?php

/**
 * The uploaded pictures of the shop's pages, without JavaScript.
 *
 * @var list<array{path: string, url: string}> $pictures
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Shop.siteImages.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Shop.siteImages.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Shop.siteImages.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body">
                <?php if ($pictures === []): ?>
                    <p class="text-secondary mb-0"><?= lang('Shop.siteImages.empty'); ?></p>
                <?php else: ?>
                    <ul class="site-image-grid list-unstyled mb-0">
                        <?php foreach ($pictures as $picture): ?>
                            <li>
                                <img src="<?= esc($picture['url'], 'attr'); ?>" alt="" loading="lazy" class="site-image-thumb">
                                <code class="d-block small text-truncate mt-1"><?= esc($picture['path']); ?></code>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
