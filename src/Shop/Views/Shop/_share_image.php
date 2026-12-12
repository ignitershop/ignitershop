<?php
/**
 * The Open Graph and Twitter picture tags of the shop's default share image
 * (Settings › Shop), for a page without a picture of its own.
 *
 * @var array{url: string, width: int, height: int, alt: string} $share from ShareImage::default()
 */
?>
    <meta property="og:image" content="<?= esc($share['url']); ?>">
    <meta property="og:image:width" content="<?= esc((string) $share['width']); ?>">
    <meta property="og:image:height" content="<?= esc((string) $share['height']); ?>">
    <meta property="og:image:alt" content="<?= esc($share['alt']); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= esc($share['url']); ?>">
