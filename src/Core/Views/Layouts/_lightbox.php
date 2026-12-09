<?php
/**
 * The full-screen viewer of public/assets/js/lightbox.js, cloned from this
 * template when a [data-lightbox] link is opened. Both layouts include it;
 * public/assets/css/lightbox.css styles it in both. One element per kind
 * of content (image, PDF frame, video, audio, a file without preview); the
 * script shows the one the link asks for.
 */
?>
<template id="lightbox-template">
    <dialog class="lightbox" aria-label="<?= esc(lang('App.lightbox.title'), 'attr'); ?>" data-counter="<?= esc(lang('App.lightbox.counter'), 'attr'); ?>">
        <div class="lightbox-bar">
            <span class="lightbox-counter" data-lightbox-counter aria-live="polite"></span>
            <span class="lightbox-caption" data-lightbox-caption></span>
            <a class="lightbox-button" data-lightbox-download download hidden hx-boost="false" title="<?= esc(lang('App.lightbox.download'), 'attr'); ?>" aria-label="<?= esc(lang('App.lightbox.download'), 'attr'); ?>"><?= icon('download'); ?></a>
            <a class="lightbox-button" data-lightbox-open target="_blank" rel="noopener" hx-boost="false" title="<?= esc(lang('App.lightbox.original'), 'attr'); ?>" aria-label="<?= esc(lang('App.lightbox.original'), 'attr'); ?>"><?= icon('external-link'); ?></a>
            <button type="button" class="lightbox-button" data-lightbox-close autofocus title="<?= esc(lang('App.lightbox.close'), 'attr'); ?>" aria-label="<?= esc(lang('App.lightbox.close'), 'attr'); ?>"><?= icon('x'); ?></button>
        </div>
        <div class="lightbox-stage" data-lightbox-stage>
            <button type="button" class="lightbox-button lightbox-prev" data-lightbox-prev aria-label="<?= esc(lang('App.lightbox.prev'), 'attr'); ?>"><?= icon('chevron-left'); ?></button>
            <img class="lightbox-image" data-lightbox-image alt="" title="<?= esc(lang('App.lightbox.zoom'), 'attr'); ?>">
            <iframe class="lightbox-frame" data-lightbox-frame hidden title="<?= esc(lang('App.lightbox.document'), 'attr'); ?>"></iframe>
            <video class="lightbox-video" data-lightbox-video hidden controls playsinline preload="metadata"></video>
            <audio class="lightbox-audio" data-lightbox-audio hidden controls preload="metadata"></audio>
            <div class="lightbox-file" data-lightbox-file hidden>
                <span class="lightbox-file-icon" data-lightbox-file-icon><?= icon('file'); ?></span>
                <p class="lightbox-file-name" data-lightbox-file-name></p>
                <p class="lightbox-file-size" data-lightbox-file-size></p>
                <p class="lightbox-file-note"><?= esc(lang('App.lightbox.noPreview')); ?></p>
                <a class="lightbox-file-download" data-lightbox-file-download download hx-boost="false"><?= icon('download'); ?><?= esc(lang('App.lightbox.download')); ?></a>
            </div>
            <p class="lightbox-note" data-lightbox-note hidden></p>
            <button type="button" class="lightbox-button lightbox-next" data-lightbox-next aria-label="<?= esc(lang('App.lightbox.next'), 'attr'); ?>"><?= icon('chevron-right'); ?></button>
        </div>
    </dialog>
</template>
