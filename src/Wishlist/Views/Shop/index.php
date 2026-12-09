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
        <ul class="mt-8 divide-y divide-line border-y border-line">
            <?php foreach ($items as $item): ?>
                <li class="flex items-center gap-4 py-4" data-wishlist-item>
                    <?php if ($item['image'] !== null): ?>
                        <a href="<?= esc($item['url'], 'attr'); ?>" tabindex="-1" aria-hidden="true" class="shrink-0">
                            <img src="<?= esc($item['image']['src'], 'attr'); ?>" srcset="<?= esc($item['image']['srcset'], 'attr'); ?>" sizes="80px"
                                 width="<?= esc((string) $item['image']['width'], 'attr'); ?>" height="<?= esc((string) $item['image']['height'], 'attr'); ?>"
                                 alt="<?= esc($item['image']['alt'], 'attr'); ?>" class="size-20 rounded object-cover" loading="lazy" decoding="async">
                        </a>
                    <?php endif; ?>
                    <div class="min-w-0 flex-1">
                        <a href="<?= esc($item['url'], 'attr'); ?>" class="font-medium underline-offset-4 hover:underline"><?= esc($item['name']); ?></a>
                        <p class="mt-1 text-sm"><?= esc($item['price']); ?></p>
                    </div>
                    <?= view('IgniterShop\Wishlist\Views\Shop\_button', [
                        'productId' => $item['id'],
                        'variantId' => null,
                        'name'      => $item['name'],
                        'saved'     => true,
                        'context'   => 'list',
                        'available' => true,
                        'message'   => null,
                        'error'     => null,
                        'refresh'   => false,
                    ], ['saveData' => false]); ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (! $loggedIn): ?>
            <p class="mt-6 text-sm text-ink-muted"><?= esc(lang('Wishlist.page.guestNote')); ?>
                <a href="<?= esc(url_to('login'), 'attr'); ?>" class="link"><?= esc(lang('Wishlist.page.signInButton')); ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
