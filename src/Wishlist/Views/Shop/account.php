<?php
/**
 * The wishlist of a signed-in customer, on the account layout.
 *
 * @var string $active key of the current page in the account navigation
 * @var list<array{id: int, name: string, url: string, image: array{src: string, srcset: string, alt: string, width: int, height: int}|null, price: string}> $items
 */
?>
<?= $this->extend(config('Layouts')->account); ?>

<?= $this->section('title'); ?><?= esc(lang('Wishlist.page.title')); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="text-4xl sm:text-5xl"><?= esc(lang('Wishlist.page.title')); ?></h1>

<?php if ($items === []) : ?>
    <p class="panel mt-6 px-5 py-6 text-ink-muted" data-wishlist-empty><?= esc(lang('Wishlist.page.empty')); ?></p>
    <p class="mt-6"><a href="<?= esc(url_to('home'), 'attr'); ?>" class="link"><?= esc(lang('Wishlist.page.browse')); ?></a></p>
<?php else : ?>
    <p class="mt-2 text-ink-muted"><?= esc(lang('Wishlist.page.intro')); ?></p>
    <?= $this->include('IgniterShop\Wishlist\Views\Shop\_items'); ?>
<?php endif; ?>
<?= $this->endSection(); ?>
