<?php

/**
 * The offer form as its own page (without htmx, or after an error of a
 * plain submit).
 *
 * @var string $name
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= esc(lang('Wishlist.offer.title', [$name])); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-wishlist'); ?>"><?= lang('Wishlist.admin.title'); ?></a></div>
        <h2 class="page-title"><?= esc(lang('Wishlist.offer.title', [$name])); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body">
                <?= $this->setVar('inline', false)->include('IgniterShop\Wishlist\Views\Admin\_offer_form'); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
