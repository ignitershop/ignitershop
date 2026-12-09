<?php

/**
 * One row of _content_rows; `__INDEX__` in the template row is replaced by
 * contentRows.add().
 *
 * @var string                $lang       language prefix, e.g. Shop.homeAdmin
 * @var string                $rowField
 * @var string                $rowIndex
 * @var list<string>          $rowCells
 * @var array<string, string> $rowColumns column => type
 * @var IgniterShop\Shop\Services\SiteImages $images
 */
$rowName    = $rowField;
$rowKey     = $rowIndex;
$rowValues  = $rowCells;
$rowTypes   = $rowColumns;
$single     = count($rowTypes) === 1;
?>
<div class="content-row" data-content-row>
    <div class="row g-2 align-items-start">
        <?php foreach (array_keys($rowTypes) as $position => $column): ?>
            <?php
            $type        = $rowTypes[$column];
            $cellId      = 'rows-' . $rowName . '-' . $rowKey . '-' . $column;
            $cellLabel   = lang($lang . '.columns.' . $rowName . '.' . $column);
            $placeholder = lang($lang . '.columnPlaceholders.' . $rowName . '.' . $column);
            $value       = $rowValues[$position] ?? '';
            ?>
            <?php // A picture gets a line of its own under the text cells ?>
            <div class="<?= $type === 'image' ? 'col-12 order-last' : 'col-12 col-md'; ?>">
                <label class="form-label small text-secondary mb-1<?= $single ? ' visually-hidden' : ''; ?>" for="<?= esc($cellId, 'attr'); ?>"><?= esc($cellLabel); ?></label>
                <?php if ($type === 'image'): ?>
                    <?= $this->setData([
                        'id'          => $cellId,
                        'name'        => $rowName . '[' . $rowKey . '][' . $column . ']',
                        'upload'      => 'uploads[' . $rowName . '][' . $rowKey . '][' . $column . ']',
                        'value'       => $value,
                        'preview'     => $images->previewUrl($value),
                        'error'       => null,
                        'placeholder' => $placeholder,
                        'max'         => 255,
                        'compact'     => true,
                        'hasHint'     => false,
                    ])->include('IgniterShop\Shop\Views\Admin\_image_field'); ?>
                <?php else: ?>
                    <input type="text" class="form-control<?= in_array($type, ['url', 'https'], true) ? ' font-monospace' : ''; ?>" id="<?= esc($cellId, 'attr'); ?>" name="<?= esc($rowName . '[' . $rowKey . '][' . $column . ']', 'attr'); ?>" value="<?= esc($value, 'attr'); ?>" maxlength="500" placeholder="<?= esc($placeholder, 'attr'); ?>"<?= in_array($type, ['url', 'https'], true) ? ' spellcheck="false"' : ''; ?>>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div class="col-auto content-row-actions" hidden x-bind:hidden="false">
            <?php if (! $single): ?>
                <span class="form-label small mb-1 d-block" aria-hidden="true">&nbsp;</span>
            <?php endif; ?>
            <div class="btn-group">
                <button type="button" class="btn btn-icon btn-sm" x-on:click="up($event)" title="<?= esc(lang('Shop.rows.up'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.rows.up'), 'attr'); ?>"><?= icon('arrow-up'); ?></button>
                <button type="button" class="btn btn-icon btn-sm" x-on:click="down($event)" title="<?= esc(lang('Shop.rows.down'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.rows.down'), 'attr'); ?>"><?= icon('arrow-down'); ?></button>
                <button type="button" class="btn btn-icon btn-sm btn-ghost-danger" x-on:click="remove($event)" title="<?= esc(lang('Shop.rows.remove'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.rows.remove'), 'attr'); ?>"><?= icon('trash'); ?></button>
            </div>
        </div>
    </div>
</div>
