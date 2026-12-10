<?php
/**
 * The saved products, shared by the storefront page and the account page.
 *
 * @var bool|null $panel cards like the other account pages instead of a ruled list
 * @var list<array{id: int, name: string, url: string, image: array{src: string, srcset: string, alt: string, width: int, height: int}|null, price: string}> $items
 */
$panel = $panel ?? false;
?>
<ul class="<?= $panel ? 'mt-6 grid gap-4' : 'mt-8 divide-y divide-line border-y border-line'; ?>">
    <?php foreach ($items as $item): ?>
        <li class="flex items-center gap-4 <?= $panel ? 'panel p-4' : 'py-4'; ?>" data-wishlist-item>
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
