<?php
/**
 * A product image: WebP with a JPEG fallback, responsive, with its size
 * set so the page does not jump while it loads.
 *
 * @var IgniterShop\Shop\ViewModels\ImageView $image
 * @var string                            $sizes
 * @var bool                              $eager the image is above the fold (the main product image)
 * @var string                            $class
 * @var bool                              $deferred optional: the image is not loaded until a script moves
 *                                                 data-src / data-srcset to src / srcset (a hidden slide of a slideshow);
 *                                                 ignored when $eager is set
 */
$deferred = ($deferred ?? false) && ! $eager;
?>
<picture>
    <?php if ($image->webpSrcset !== null): ?>
        <source type="image/webp" <?= $deferred ? 'data-' : ''; ?>srcset="<?= esc($image->webpSrcset); ?>" sizes="<?= esc($sizes); ?>">
    <?php endif; ?>
    <img <?= $deferred ? 'data-' : ''; ?>src="<?= esc($image->src); ?>" <?= $deferred ? 'data-' : ''; ?>srcset="<?= esc($image->jpegSrcset); ?>" sizes="<?= esc($sizes); ?>"
         width="<?= esc((string) $image->width); ?>" height="<?= esc((string) $image->height); ?>"
         alt="<?= esc($image->alt); ?>" class="<?= esc($class); ?>"
         <?= $eager ? 'fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async">
</picture>
