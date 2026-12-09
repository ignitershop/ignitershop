<?php

/**
 * The uploaded pictures to pick from, inside an image field
 * (`imageField.pick()`), or on their own page.
 *
 * @var list<array{path: string, url: string}> $pictures
 */
?>
<?php if ($pictures === []): ?>
    <p class="text-secondary small mb-0" data-site-images-empty><?= lang('Shop.siteImages.empty'); ?></p>
<?php else: ?>
    <ul class="site-image-grid list-unstyled mb-0" data-site-images>
        <?php foreach ($pictures as $picture): ?>
            <li>
                <button type="button" class="site-image-pick" data-path="<?= esc($picture['path'], 'attr'); ?>" data-url="<?= esc($picture['url'], 'attr'); ?>" x-on:click="pick($event)" title="<?= esc($picture['path'], 'attr'); ?>">
                    <img src="<?= esc($picture['url'], 'attr'); ?>" alt="<?= esc(lang('Shop.siteImages.choose') . ': ' . basename($picture['path']), 'attr'); ?>" loading="lazy">
                </button>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
