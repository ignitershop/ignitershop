<?php

/**
 * The empty state of an admin list: the list's own text, then with active
 * filters a note that nothing matches them and a link to the list without
 * its query, otherwise, where the list can create something, the action
 * to create the first one.
 *
 *     view('IgniterShop\Core\Views\Layouts\Admin\_empty', [
 *         'icon' => 'discount', 'title' => lang('Discounts.admin.empty'),
 *         'filtered' => $q !== '', 'clearUrl' => url_to('admin-discounts'),
 *         'action' => ['url' => url_to('admin-discount-new'), 'label' => lang('Discounts.admin.new')],
 *     ], ['saveData' => false])
 *
 * @var string                                  $icon
 * @var string                                  $title
 * @var string|null                             $subtitle shown without filters
 * @var bool|null                               $filtered whether the list is filtered
 * @var string|null                             $clearUrl the list without filters
 * @var array{url: string, label: string}|null $action   create the first one
 */
// The renderer keeps data other views saved (a form's `action` URL, for
// example), so take only values of the documented type.
$subtitle = is_string($subtitle ?? null) ? $subtitle : null;
$filtered = ($filtered ?? false) === true;
$clearUrl = is_string($clearUrl ?? null) ? $clearUrl : null;
$action   = is_array($action ?? null) ? $action : null;
?>
<div class="empty">
    <div class="empty-icon"><?= icon($filtered ? 'filter-off' : $icon); ?></div>
    <p class="empty-title"><?= esc($title); ?></p>
    <?php if ($filtered): ?>
        <p class="empty-subtitle text-secondary"><?= lang('App.admin.noMatches'); ?></p>
        <?php if ($clearUrl !== null): ?>
            <div class="empty-action">
                <a href="<?= esc($clearUrl, 'attr'); ?>" class="btn"><?= icon('filter-off'); ?><?= lang('App.admin.clearFilters'); ?></a>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($subtitle !== null): ?>
            <p class="empty-subtitle text-secondary"><?= esc($subtitle); ?></p>
        <?php endif; ?>
        <?php if ($action !== null): ?>
            <div class="empty-action">
                <a href="<?= esc($action['url'], 'attr'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= esc($action['label']); ?></a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
