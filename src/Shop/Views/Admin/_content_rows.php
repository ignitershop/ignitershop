<?php

/**
 * The rows of a `lines` field (ContentSettings::COLUMNS): one input per
 * cell, posted as `field[row][column]`. The stored rows plus one empty row
 * are rendered by the server, so without JavaScript a row can be added
 * per save; `contentRows` (content-rows.js) adds, removes and moves rows.
 *
 * @var string                $lang       language prefix, e.g. Shop.homeAdmin
 * @var string                $field
 * @var list<list<string>>    $fieldRows
 * @var array<string, string> $rowColumns column => type
 * @var bool                  $invalid
 */
$rowsField   = $field;
$rowsColumns = $rowColumns;
$rowsInvalid = $invalid;
$rowsList    = [...$fieldRows, array_fill(0, count($rowColumns), '')];
?>
<div class="content-rows<?= $rowsInvalid ? ' is-invalid' : ''; ?>" x-data="contentRows" data-content-rows="<?= esc($rowsField, 'attr'); ?>" aria-labelledby="<?= esc('home-' . $rowsField, 'attr'); ?>" role="group">
    <div class="content-rows-list" x-ref="rows">
        <?php foreach ($rowsList as $index => $cells): ?>
            <?= $this->setData(['rowField' => $rowsField, 'rowIndex' => (string) $index, 'rowCells' => $cells, 'rowColumns' => $rowsColumns])
                ->include('IgniterShop\Shop\Views\Admin\_content_row'); ?>
        <?php endforeach; ?>
    </div>
    <template x-ref="template">
        <?= $this->setData(['rowField' => $rowsField, 'rowIndex' => '__INDEX__', 'rowCells' => array_fill(0, count($rowsColumns), ''), 'rowColumns' => $rowsColumns])
            ->include('IgniterShop\Shop\Views\Admin\_content_row'); ?>
    </template>
    <button type="button" class="btn btn-sm mt-1" x-on:click="add()" hidden x-bind:hidden="false"><?= icon('plus'); ?> <?= lang('Shop.rows.add'); ?></button>
</div>
