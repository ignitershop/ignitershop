<?php
/**
 * The list of requests. Rendered inside the page and returned alone to htmx
 * after a filter or search.
 *
 * @var list<\IgniterShop\Inquiries\Entities\Inquiry> $inquiries
 * @var int                                       $total
 * @var int                                       $page
 * @var int                                       $pageCount
 * @var string                                    $status
 * @var string                                    $q
 * @var string                                    $type
 */
$pageUrl = static fn (int $number): string => url_to('admin-inquiries') . '?' . http_build_query(array_filter(
    ['type' => $type, 'status' => $status, 'q' => $q, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<div id="inquiries-table">
    <?php if ($inquiries === []) : ?>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'ruler-measure', 'title' => lang('Inquiries.admin.empty'), 'filtered' => $q !== '' || $status !== '' || $type !== '', 'clearUrl' => url_to('admin-inquiries')], ['saveData' => false]); ?>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                <tr>
                    <th><?= lang('Inquiries.fields.number'); ?></th>
                    <th><?= lang('Inquiries.fields.product'); ?></th>
                    <th><?= lang('Inquiries.fields.request'); ?></th>
                    <th><?= lang('Inquiries.fields.customer'); ?></th>
                    <th class="text-end"><?= lang('Inquiries.fields.total'); ?></th>
                    <th><?= lang('Inquiries.fields.status'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($inquiries as $inquiry) : ?>
                    <tr data-inquiry="<?= esc((string) $inquiry->id, 'attr'); ?>">
                        <td><a href="<?= url_to('admin-inquiry-show', $inquiry->id); ?>"><?= esc($inquiry->number); ?></a><div class="text-secondary"><?= esc($inquiry->submitted_at->toLocalizedString(lang('App.formats.date'))); ?></div></td>
                        <td><?= esc($inquiry->product_name ?? lang('Inquiries.admin.general')); ?><?php if ($inquiry->variant_label !== null) : ?><div class="text-secondary"><?= esc($inquiry->variant_label); ?></div><?php endif; ?></td>
                        <td><span class="badge <?= esc($inquiry->type()->badge(), 'attr'); ?>" data-inquiry-type="<?= esc($inquiry->type()->key(), 'attr'); ?>"><?= esc($inquiry->type()->label()); ?></span> <?= esc($inquiry->summary()); ?><div class="text-secondary">× <?= esc((string) $inquiry->quantity); ?></div></td>
                        <td><?= esc($inquiry->name); ?><div class="text-secondary"><?= esc($inquiry->email); ?></div></td>
                        <td class="text-end"><?= $inquiry->hasQuote() ? esc(format_money($inquiry->totalGross())) : '—'; ?></td>
                        <td><span class="badge <?= esc($inquiry->status()->badge(), 'attr'); ?>"><?= esc($inquiry->status()->label()); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div class="card-footer d-flex align-items-center">
        <p class="m-0 text-secondary"><?= lang('Inquiries.admin.total', [$total]); ?></p>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
    </div>
</div>
