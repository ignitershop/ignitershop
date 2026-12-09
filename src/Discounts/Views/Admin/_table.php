<?php

use CodeIgniter\I18n\Time;

/**
 * The list of discounts. Rendered inside the page and returned alone to
 * htmx after a filter or search.
 *
 * @var list<\IgniterShop\Discounts\Entities\Discount> $discounts
 * @var int                                        $total
 * @var int                                        $page
 * @var int                                        $pageCount
 * @var string                                     $q
 * @var string                                     $status
 * @var string                                     $type
 */
$pageUrl = static fn (int $number): string => url_to('admin-discounts') . '?' . http_build_query(array_filter(
    ['q' => $q, 'status' => $status, 'type' => $type, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
$date = static fn (?Time $time): string => $time instanceof Time ? $time->toLocalizedString(lang('App.formats.dateTime')) : '…';
?>
<div id="discounts-table">
    <?php if ($discounts === []) : ?>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'discount', 'title' => lang('Discounts.admin.empty'), 'filtered' => $q !== '' || $status !== '' || $type !== '', 'clearUrl' => url_to('admin-discounts'), 'action' => ['url' => url_to('admin-discount-new'), 'label' => lang('Discounts.admin.new')]], ['saveData' => false]); ?>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                <tr>
                    <th><?= lang('Discounts.admin.fields.name'); ?></th>
                    <th><?= lang('Discounts.admin.fields.code'); ?></th>
                    <th class="text-end"><?= lang('Discounts.admin.fields.value'); ?></th>
                    <th><?= lang('Discounts.admin.fields.validity'); ?></th>
                    <th class="text-end"><?= lang('Discounts.admin.fields.used'); ?></th>
                    <th><?= lang('Discounts.admin.fields.status'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($discounts as $discount) : ?>
                    <tr data-discount="<?= esc((string) $discount->id, 'attr'); ?>">
                        <td><a href="<?= url_to('admin-discount-edit', $discount->id); ?>"><?= esc($discount->name()); ?></a><div class="text-secondary"><?= esc($discount->scope()->label()); ?></div></td>
                        <td><?= $discount->isAutomatic() ? '<span class="text-secondary">' . lang('Discounts.admin.automatic') . '</span>' : '<code>' . esc((string) $discount->code) . '</code>'; ?></td>
                        <td class="text-end"><?= esc($discount->valueLabel()); ?></td>
                        <td><?php if ($discount->starts_at === null && $discount->ends_at === null) : ?>—<?php else : ?><?= esc($date($discount->starts_at)); ?> – <?= esc($date($discount->ends_at)); ?><?php endif; ?></td>
                        <td class="text-end"><?= esc((string) $discount->used_count); ?> / <?= $discount->usage_limit === null ? lang('Discounts.admin.noLimit') : esc((string) $discount->usage_limit); ?></td>
                        <td><span class="badge <?= esc($discount->statusBadge(), 'attr'); ?>"><?= lang('Discounts.admin.statuses.' . $discount->status()); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div class="card-footer d-flex align-items-center">
        <p class="m-0 text-secondary"><?= lang('Discounts.admin.total', [$total]); ?></p>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
    </div>
</div>
