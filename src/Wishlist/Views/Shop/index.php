<?php
/**
 * The visitor's wishlist.
 *
 * @var bool $available whether the visitor may keep a list
 * @var bool $loggedIn
 * @var list<array{id: int, name: string, url: string, image: array{src: string, srcset: string, alt: string, width: int, height: int}|null, price: string}> $items
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Wishlist.page.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-4xl py-10">
    <h1 class="font-display text-3xl font-semibold"><?= esc(lang('Wishlist.page.title')); ?></h1>

    <?php if (! $available): ?>
        <p class="mt-4"><?= esc(lang('Wishlist.page.signIn')); ?></p>
        <p class="mt-6"><a href="<?= esc(url_to('login'), 'attr'); ?>" class="btn btn-primary"><?= esc(lang('Wishlist.page.signInButton')); ?></a></p>
    <?php elseif ($items === []): ?>
        <p class="mt-4 text-ink-muted" data-wishlist-empty><?= esc(lang('Wishlist.page.empty')); ?></p>
        <p class="mt-6"><a href="<?= esc(url_to('home'), 'attr'); ?>" class="link"><?= esc(lang('Wishlist.page.browse')); ?></a></p>
    <?php else: ?>
        <p class="mt-2 text-ink-muted"><?= esc(lang('Wishlist.page.intro')); ?></p>
        <?= $this->include('IgniterShop\Wishlist\Views\Shop\_items'); ?>
        <?php if (! $loggedIn): ?>
            <p class="mt-6 text-sm text-ink-muted"><?= esc(lang('Wishlist.page.guestNote')); ?>
                <a href="<?= esc(url_to('login'), 'attr'); ?>" class="link"><?= esc(lang('Wishlist.page.signInButton')); ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
