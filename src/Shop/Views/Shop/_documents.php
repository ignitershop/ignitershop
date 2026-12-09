<?php
/**
 * The product's public documents: each opens in the viewer
 * (public/assets/js/lightbox.js: a PDF in a frame, a video or audio in its
 * player, anything else as a download card), with a direct download link
 * beside it. Without JavaScript the name is a plain link to the file.
 *
 * @var list<array{label: string, name: string, kind: string, mime: string, type: string, size: string, url: string, downloadUrl: string}> $documents
 */
?>
<section aria-labelledby="product-documents" class="grid gap-5 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16" data-product-documents>
    <h2 id="product-documents" class="font-display text-4xl leading-none lg:text-5xl"><?= esc(lang('Shop.documents.title')); ?></h2>
    <ul class="grid gap-3 sm:grid-cols-2">
        <?php foreach ($documents as $document): ?>
            <li class="flex items-center gap-3 rounded-card border border-line bg-surface p-3">
                <a href="<?= esc($document['url'], 'attr'); ?>" hx-boost="false" class="flex min-w-0 grow items-center gap-3 hover:text-accent-ink"
                   data-lightbox="product-documents" data-lightbox-type="<?= esc($document['kind'], 'attr'); ?>"
                   data-caption="<?= esc($document['label'], 'attr'); ?>" data-name="<?= esc($document['name'], 'attr'); ?>"
                   data-size="<?= esc($document['size'], 'attr'); ?>" data-download="<?= esc($document['downloadUrl'], 'attr'); ?>"
                   aria-label="<?= esc(lang('Shop.documents.preview', [$document['label']]), 'attr'); ?>">
                    <span class="shrink-0 text-ink-muted [&_svg]:size-8" data-lightbox-icon><?= media_icon($document['mime']); ?></span>
                    <span class="min-w-0">
                        <span class="block truncate font-medium"><?= esc($document['label']); ?></span>
                        <span class="block text-sm text-ink-muted"><?= esc(lang('Shop.documents.type', [$document['type'], $document['size']])); ?></span>
                    </span>
                </a>
                <a href="<?= esc($document['downloadUrl'], 'attr'); ?>" hx-boost="false" download
                   class="shrink-0 rounded-full p-2 text-ink-muted hover:bg-surface-muted hover:text-ink [&_svg]:size-5"
                   title="<?= esc(lang('Shop.documents.download'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.documents.download') . ': ' . $document['label'], 'attr'); ?>"><?= icon('download'); ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
