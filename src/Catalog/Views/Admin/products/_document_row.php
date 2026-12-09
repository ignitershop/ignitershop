<?php

/**
 * One product document in the admin list (productDocuments in
 * public/assets/js/product-documents.js): drag to reorder; the title and
 * the public switch are saved as they change; the preview opens in the
 * viewer (public/assets/js/lightbox.js). Needs helper('media').
 *
 * @var int                                                                                                                                                                  $product
 * @var array{id: int, title: string, name: string, mime: string, kind: string, size: int, isPublic: bool, previewUrl: string, downloadUrl: string, publicUrl: string} $document
 */
$id    = $document['id'];
$label = $document['title'] === '' ? $document['name'] : $document['title'];
$size  = media_size($document['size']);
?>
<li class="document-row" x-sort:item="<?= $id; ?>" data-document-id="<?= $id; ?>">
    <span class="document-row-handle" x-sort:handle title="<?= esc(lang('Catalog.documents.drag'), 'attr'); ?>"><?= icon('grip-vertical'); ?></span>
    <a href="<?= esc($document['previewUrl'], 'attr'); ?>" hx-boost="false" class="document-row-icon" data-lightbox="product-documents"
       data-lightbox-type="<?= esc($document['kind'], 'attr'); ?>" data-caption="<?= esc($label, 'attr'); ?>" data-name="<?= esc($document['name'], 'attr'); ?>"
       data-size="<?= esc($size, 'attr'); ?>" data-download="<?= esc($document['downloadUrl'], 'attr'); ?>"
       title="<?= esc(lang('Catalog.documents.preview'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.documents.preview') . ': ' . $label, 'attr'); ?>"><span data-lightbox-icon><?= media_icon($document['mime']); ?></span></a>
    <form class="document-row-body" method="post" action="<?= url_to('admin-catalog-product-document-save', $product, $id); ?>"
          hx-post="<?= url_to('admin-catalog-product-document-save', $product, $id); ?>" hx-trigger="change, input delay:800ms" hx-swap="none">
        <?= csrf_field(); ?>
        <label class="visually-hidden" for="document-<?= $id; ?>-title"><?= lang('Catalog.documents.titleLabel'); ?></label>
        <input type="text" class="form-control form-control-sm" id="document-<?= $id; ?>-title" name="title" value="<?= esc($document['title'], 'attr'); ?>" maxlength="255"
               placeholder="<?= esc($document['name'], 'attr'); ?>">
        <div class="document-row-meta">
            <span class="text-secondary small text-truncate" title="<?= esc($document['name'], 'attr'); ?>"><?= esc($document['name']); ?> · <?= esc($size); ?></span>
            <label class="form-check form-switch form-check-inline mb-0 ms-auto">
                <input class="form-check-input" type="checkbox" name="is_public" value="1"<?= $document['isPublic'] ? ' checked' : ''; ?>>
                <span class="form-check-label small"><?= lang('Catalog.documents.public'); ?></span>
            </label>
        </div>
        <noscript><button type="submit" class="btn btn-sm mt-2"><?= lang('Catalog.admin.save'); ?></button></noscript>
    </form>
    <div class="document-row-actions">
        <a href="<?= esc($document['downloadUrl'], 'attr'); ?>" hx-boost="false" class="btn btn-ghost-secondary btn-icon btn-sm"
           title="<?= esc(lang('Catalog.documents.download'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.documents.download'), 'attr'); ?>"><?= icon('download'); ?></a>
        <form method="post" action="<?= url_to('admin-catalog-product-document-delete', $product, $id); ?>"
              hx-post="<?= url_to('admin-catalog-product-document-delete', $product, $id); ?>" hx-target="closest li" hx-swap="outerHTML"
              hx-confirm="<?= esc(lang('Catalog.documents.deleteConfirm', [$label]), 'attr'); ?>">
            <?= csrf_field(); ?>
            <button type="submit" class="btn btn-ghost-danger btn-icon btn-sm" title="<?= esc(lang('Catalog.admin.delete'), 'attr'); ?>" aria-label="<?= esc(lang('Catalog.admin.delete'), 'attr'); ?>"><?= icon('trash'); ?></button>
        </form>
    </div>
</li>
