<?php
/**
 * Product images: a large main image and thumbnails to switch between them
 * (productGallery in public/assets/js/product-gallery.js). A click on the
 * main image opens the full-screen viewer (public/assets/js/lightbox.js),
 * which browses all of them.
 *
 * A rendering or an AI-edited photo carries a badge, and the viewer shows
 * what it means (data-note), so a zoomed-in image is marked as well.
 *
 * Without JavaScript the main image and the thumbnails link to the
 * full-size image; htmx leaves those links alone (hx-boost="false").
 *
 * The link around the main image is a block, not a flex box: a flex item
 * would keep the width the image asks for in `sizes`, and on a wide screen a
 * portrait photo would leave a band beside it instead of filling the square
 * and being cropped (object-cover).
 *
 * @var list<IgniterShop\Shop\ViewModels\ImageView> $images
 */
$count = count($images);
?>
<section aria-label="<?= esc(lang('Shop.gallery.label')); ?>" class="space-y-3"<?= $count > 1 ? ' x-data="productGallery"' : ''; ?>>
    <div class="gallery-frame group relative touch-pan-y overflow-hidden rounded-card border-2 border-line bg-surface p-2 shadow-[6px_6px_0_var(--color-offset)] sm:p-2.5" data-gallery-stage>
        <?php foreach ($images as $index => $image): ?>
            <figure class="gallery-slide relative" data-gallery-slide data-variant-id="<?= esc((string) ($image->variantId ?? '')); ?>" <?= $index === 0 ? '' : 'hidden'; ?>>
                <a href="<?= esc($image->largest); ?>" hx-boost="false" data-lightbox="product" data-caption="<?= esc($image->alt); ?>"<?= $image->badge !== null ? ' data-note="' . esc($image->badge . ': ' . $image->badgeHint, 'attr') . '"' : ''; ?>
                   class="block aspect-square cursor-zoom-in overflow-hidden rounded-[10px] bg-surface-muted relative after:pointer-events-none after:absolute after:inset-0 after:z-10 after:rounded-[10px] after:content-[''] focus-visible:outline-none focus-visible:after:ring-3 focus-visible:after:ring-ink focus-visible:after:ring-inset"
                   aria-label="<?= esc(lang('Shop.gallery.enlarge', [$image->alt])); ?>">
                    <?= $this->setVar('image', $image)
                        ->setVar('sizes', '(min-width: 768px) 560px, 100vw')
                        ->setVar('eager', $index === 0)
                        ->setVar('deferred', false)
                        ->setVar('class', 'gallery-image h-full w-full object-cover')
                        ->include('IgniterShop\Shop\Views\Shop\_picture'); ?>
                </a>
                <?php if ($image->badge !== null): ?>
                    <figcaption class="pointer-events-none absolute top-3 left-3 z-20 rounded-full bg-surface/90 px-2.5 py-1 text-xs font-bold text-ink-muted shadow-sm" title="<?= esc((string) $image->badgeHint, 'attr'); ?>">
                        <?= esc($image->badge); ?><span class="sr-only">: <?= esc((string) $image->badgeHint); ?></span>
                    </figcaption>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
        <span class="pointer-events-none absolute right-5 bottom-5 z-20 inline-flex sm:right-[1.375rem] sm:bottom-[1.375rem] items-center gap-1 rounded-full bg-ink/70 px-2.5 py-1 text-xs text-white" aria-hidden="true">
            <?= icon('zoom-in', 'size-4'); ?><?= esc(lang('Shop.gallery.zoom')); ?>
        </span>
        <?php if ($count > 1): ?>
            <button type="button" x-on:click="previous" aria-label="<?= esc(lang('Shop.gallery.previous')); ?>" hidden x-bind:hidden="false"
                    class="absolute top-1/2 left-3 inline-flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/90 text-ink shadow transition hover:bg-surface md:opacity-0 md:group-hover:opacity-100 md:focus-visible:opacity-100">
                <?= icon('chevron-left', 'size-5'); ?>
            </button>
            <button type="button" x-on:click="next" aria-label="<?= esc(lang('Shop.gallery.next')); ?>" hidden x-bind:hidden="false"
                    class="absolute top-1/2 right-3 inline-flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/90 text-ink shadow transition hover:bg-surface md:opacity-0 md:group-hover:opacity-100 md:focus-visible:opacity-100">
                <?= icon('chevron-right', 'size-5'); ?>
            </button>
        <?php endif; ?>
    </div>
    <?php if ($count > 1): ?>
        <ul class="flex snap-x gap-2.5 overflow-x-auto p-1" aria-label="<?= esc(lang('Shop.gallery.thumbnails')); ?>" x-on:keydown="navigate">
            <?php foreach ($images as $index => $image): ?>
                <li class="shrink-0 snap-start">
                    <a href="<?= esc($image->largest); ?>" hx-boost="false" data-gallery-thumb data-index="<?= esc((string) $index); ?>"
                       aria-current="<?= $index === 0 ? 'true' : 'false'; ?>"
                       aria-label="<?= esc(lang('Shop.gallery.show', [$index + 1, $count, $image->alt])); ?>"
                       x-on:click="select"
                       class="block overflow-hidden rounded-[10px] bg-surface-muted opacity-55 transition duration-300 hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink aria-[current=true]:opacity-100 aria-[current=true]:ring-2 aria-[current=true]:ring-accent aria-[current=true]:ring-offset-2 aria-[current=true]:ring-offset-canvas">
                        <img src="<?= esc($image->thumbnail); ?>" width="<?= esc((string) $image->thumbnailWidth); ?>" height="<?= esc((string) $image->thumbnailHeight); ?>"
                             alt="" loading="lazy" decoding="async" class="size-16 object-cover transition-transform duration-300 hover:scale-105 sm:size-20">
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
