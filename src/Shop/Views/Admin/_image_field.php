<?php

use IgniterShop\Shop\Services\SiteImages;

/**
 * A picture field of an admin form: a preview, an upload, a choice from
 * the pictures uploaded before (loaded with htmx) and, under "Advanced",
 * the path under public/ that is actually stored. Without JavaScript the
 * upload and the path still work as plain inputs (the form must be
 * multipart). Behaviour: `imageField` (image-field.js).
 *
 * @var string      $id          id of the file input; the path input gets `-path`
 * @var string      $name        name of the path input, e.g. `heroImage1` or `people[0][photo]`
 * @var string      $upload      name of the file input, e.g. `uploads[heroImage1]`
 * @var string      $value       the stored path
 * @var string|null $preview     URL of the stored picture, null when there is none
 * @var string|null $error
 * @var string      $placeholder of the path input
 * @var int         $max         longest path
 * @var bool        $compact     smaller preview, e.g. in a row
 * @var bool        $hasHint     the caller shows a hint with the id `{$id}-hint` next to the field
 */
$compact ??= false;
$hasHint ??= false;
$invalid = $error !== null ? ' is-invalid' : '';
$pathDescribedBy = $id . '-path-hint' . ($error !== null ? ' ' . $id . '-error' : '');
?>
<div class="site-image<?= $compact ? ' site-image-compact' : ''; ?>" x-data="imageField" data-site-image>
    <div class="site-image-preview">
        <img src="<?= esc($preview ?? '', 'attr'); ?>" alt="" x-ref="preview"<?= $preview === null ? ' hidden' : ''; ?> data-site-image-preview>
        <span class="site-image-empty" x-ref="empty"<?= $preview === null ? '' : ' hidden'; ?>><?= icon('photo'); ?></span>
    </div>
    <div class="site-image-controls">
        <input type="file" class="form-control<?= $compact ? ' form-control-sm' : ''; ?><?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($upload, 'attr'); ?>" accept="<?= esc(SiteImages::accept(), 'attr'); ?>"<?= field_aria($id, $hasHint, $error !== null); ?> x-ref="file" x-on:change="chosen()">
        <div class="btn-list mt-2" hidden x-bind:hidden="false">
            <button type="button" class="btn btn-sm" hx-get="<?= esc(url_to('admin-site-images'), 'attr'); ?>" hx-target="next .site-image-library" hx-swap="innerHTML"><?= icon('photo-search'); ?> <?= lang('Shop.siteImages.choose'); ?></button>
            <button type="button" class="btn btn-sm btn-ghost-danger" x-on:click="clear()" x-bind:disabled="isEmpty"><?= icon('trash'); ?> <?= lang('Shop.siteImages.remove'); ?></button>
        </div>
        <div class="site-image-library" x-ref="library"></div>
        <details class="site-image-advanced mt-2"<?= $error !== null ? ' open' : ''; ?>>
            <summary class="small text-secondary"><?= lang('Shop.siteImages.advanced'); ?></summary>
            <label class="form-label small mt-2" for="<?= esc($id . '-path', 'attr'); ?>"><?= lang('Shop.siteImages.path'); ?></label>
            <input type="text" class="form-control form-control-sm font-monospace<?= $invalid; ?>" id="<?= esc($id . '-path', 'attr'); ?>" name="<?= esc($name, 'attr'); ?>" value="<?= esc($value, 'attr'); ?>" maxlength="<?= $max; ?>" placeholder="<?= esc($placeholder, 'attr'); ?>" spellcheck="false" aria-describedby="<?= esc($pathDescribedBy, 'attr'); ?>"<?= $error !== null ? ' aria-invalid="true"' : ''; ?> x-ref="path" x-on:input="typed()">
            <small class="form-hint" id="<?= esc($id . '-path-hint', 'attr'); ?>"><?= lang('Shop.siteImages.pathHint'); ?></small>
        </details>
        <?php if ($error !== null): ?>
            <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
        <?php endif; ?>
    </div>
</div>
