<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Cart.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop py-10">
    <?= $this->setVar('step', 1)->include('IgniterShop\Cart\Views\Shop\_steps'); ?>

    <h1 class="mt-8 text-5xl sm:text-6xl"><?= esc(lang('Cart.title')); ?></h1>

    <?= $this->include('IgniterShop\Cart\Views\Shop\_cart'); ?>
</main>
<?= $this->endSection(); ?>
