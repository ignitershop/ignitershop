<?php
/**
 * The `head` section of a storefront page: description, canonical URL,
 * hreflang alternates, Open Graph, Twitter card and JSON-LD.
 *
 * @var IgniterShop\Shop\ViewModels\PageMeta $meta
 */

use IgniterShop\Shop\Libraries\ShareImage;

?>
<?php if ($meta->noindex): ?>
    <meta name="robots" content="noindex, follow">
<?php endif; ?>
<?php if ($meta->description !== ''): ?>
    <meta name="description" content="<?= esc($meta->description); ?>">
<?php endif; ?>
    <link rel="canonical" href="<?= esc($meta->canonical); ?>">
<?php foreach ($meta->alternates as $hreflang => $href): ?>
    <link rel="alternate" hreflang="<?= esc($hreflang); ?>" href="<?= esc($href); ?>">
<?php endforeach; ?>
    <meta property="og:type" content="<?= esc($meta->type); ?>">
    <meta property="og:site_name" content="<?= esc((string) setting('Shop.name')); ?>">
    <meta property="og:locale" content="<?= esc(lang('Shop.meta.ogLocale', [], service('request')->getLocale())); ?>">
    <meta property="og:title" content="<?= esc($meta->socialTitle); ?>">
    <meta property="og:url" content="<?= esc($meta->canonical); ?>">
<?php if ($meta->description !== ''): ?>
    <meta property="og:description" content="<?= esc($meta->description); ?>">
<?php endif; ?>
<?php if ($meta->image !== null): ?>
    <meta property="og:image" content="<?= esc($meta->image->largest); ?>">
    <meta property="og:image:width" content="<?= esc((string) $meta->image->width); ?>">
    <meta property="og:image:height" content="<?= esc((string) $meta->image->height); ?>">
    <meta property="og:image:alt" content="<?= esc($meta->image->alt); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= esc($meta->image->largest); ?>">
<?php else: ?>
<?php // No picture of its own: the shop's default share image, else a plain summary card ?>
<?php $share = ShareImage::default(); ?>
<?php if ($share !== null): ?>
<?= $this->setVar('share', $share)->include('IgniterShop\Shop\Views\Shop\_share_image'); ?>
<?php else: ?>
    <meta name="twitter:card" content="summary">
<?php endif; ?>
<?php endif; ?>
    <meta name="twitter:title" content="<?= esc($meta->title); ?>">
<?php if ($meta->description !== ''): ?>
    <meta name="twitter:description" content="<?= esc($meta->description); ?>">
<?php endif; ?>
<?php foreach ($meta->jsonLd as $block): ?>
    <script type="application/ld+json"><?= $block; // JSON_HEX_TAG-encoded (ProductJsonLd::FLAGS)?></script>
<?php endforeach; ?>
