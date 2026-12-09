<?php

/**
 * One product image in the admin grid (productImages in
 * public/assets/js/product-images.js): drag to reorder, the first one is
 * the main image; alt text, kind (photo or rendering) and variant are
 * saved as they change.
 *
 * @var int                                                                                                  $product
 * @var array{id: int, url: string, large: string, width: int, height: int, alt: string, kind: string, variantId: string, position: int} $image
 * @var array<int, string>                                                                                   $variantChoices
 */
$id = $image['id'];
?>
<li class="image-card" x-sort:item="<?= $id; ?>" data-image-id="<?= $id; ?>">
    <div class="image-card-media" x-sort:handle title="<?= esc(lang('Catalog.images.drag'), 'attr'); ?>">
        <img src="<?= esc($image['url'], 'attr'); ?>" width="<?= $image['width']; ?>" height="<?= $image['height']; ?>" alt="" loading="lazy" decoding="async">
        <span class="badge bg-primary text-primary-fg image-card-main"><?= icon('star'); ?><?= lang('Catalog.images.main'); ?></span>
    </div>
    <form class="image-card-body" method="post" action="<?= url_to('admin-catalog-product-image-save', $product, $id); ?>"
          hx-post="<?= url_to('admin-catalog-product-image-save', $product, $id); ?>" hx-trigger="change, input delay:800ms" hx-swap="none">
        <?= csrf_field(); ?>
        <label class="visually-hidden" for="image-<?= $id; ?>-alt"><?= lang('Catalog.fields.alt'); ?></label>
        <input type="text" class="form-control form-control-sm" id="image-<?= $id; ?>-alt" name="alt" value="<?= esc($image['alt'], 'attr'); ?>" maxlength="255"
               placeholder="<?= esc(lang('Catalog.images.altPlaceholder'), 'attr'); ?>">
        <label class="visually-hidden" for="image-<?= $id; ?>-kind"><?= lang('Catalog.images.kind'); ?></label>
        <select class="form-select form-select-sm mt-2" id="image-<?= $id; ?>-kind" name="kind">
            <?php foreach (IgniterShop\Catalog\Entities\ProductImage::KINDS as $kind): ?>
                <option value="<?= $kind; ?>"<?= $kind === $image['kind'] ? ' selected' : ''; ?>><?= lang('Catalog.images.kinds.' . $kind); ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($variantChoices !== []): ?>
            <label class="visually-hidden" for="image-<?= $id; ?>-variant"><?= lang('Catalog.images.variant'); ?></label>
            <select class="form-select form-select-sm mt-2" id="image-<?= $id; ?>-variant" name="variant_id">
                <option value=""><?= lang('Catalog.images.allVariants'); ?></option>
                <?php foreach ($variantChoices as $variantId => $variantLabel): ?>
                    <option value="<?= $variantId; ?>"<?= (string) $variantId === $image['variantId'] ? ' selected' : ''; ?>><?= esc($variantLabel); ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <noscript><button type="submit" class="btn btn-sm mt-2"><?= lang('Catalog.admin.save'); ?></button></noscript>
    </form>
    <div class="image-card-actions">
        <a href="<?= esc($image['large'], 'attr'); ?>" hx-boost="false" data-lightbox="product-images" data-caption="<?= esc($image['alt'], 'attr'); ?>"
           class="btn btn-ghost-secondary btn-icon btn-sm" title="<?= esc(lang('Catalog.images.preview'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.images.preview'), 'attr'); ?>"><?= icon('zoom-in'); ?></a>
        <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm image-card-make-main" x-on:click="makeMain($event)"
                title="<?= esc(lang('Catalog.images.makeMain'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.images.makeMain'), 'attr'); ?>"><?= icon('star'); ?></button>
        <form method="post" action="<?= url_to('admin-catalog-product-image-delete', $product, $id); ?>" class="ms-auto"
              hx-post="<?= url_to('admin-catalog-product-image-delete', $product, $id); ?>" hx-target="closest li" hx-swap="outerHTML"
              hx-confirm="<?= esc(lang('Catalog.images.deleteConfirm'), 'attr'); ?>">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-ghost-danger btn-icon btn-sm" title="<?= esc(lang('Catalog.admin.delete'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.delete'), 'attr'); ?>"><?= icon('trash'); ?></button>
        </form>
    </div>
</li>
