<?php

use CodeIgniter\I18n\Time;

/**
 * The ranking. Rendered inside the page and returned alone to htmx after
 * a change of the period. "Offer a discount" opens the form in the hidden
 * row under the product.
 *
 * @var list<array{product_id: int, name: string, sku: string|null, lists: int, members: int, guests: int, last_saved: string|null, reachable: int}> $rows
 * @var int  $total
 * @var int  $page
 * @var int  $pageCount
 * @var int  $period
 * @var int  $offset
 * @var bool $canEdit  whether the user may open the product
 * @var bool $canOffer whether the user may create discounts, which an offer does
 */
$pageUrl = static fn (int $number): string => url_to('admin-wishlist') . '?' . http_build_query(['period' => $period] + ($number > 1 ? ['page' => $number] : []));
?>
<div id="wishlist-table">
    <?php if ($rows === []): ?>
        <div class="empty">
            <div class="empty-icon"><?= icon('heart'); ?></div>
            <p class="empty-title"><?= lang('Wishlist.admin.empty'); ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                <tr>
                    <th class="w-1">#</th>
                    <th><?= lang('Wishlist.admin.columns.product'); ?></th>
                    <th class="text-end"><?= lang('Wishlist.admin.columns.lists'); ?></th>
                    <th class="text-end"><?= lang('Wishlist.admin.columns.members'); ?></th>
                    <th class="text-end"><?= lang('Wishlist.admin.columns.guests'); ?></th>
                    <th class="text-end"><?= lang('Wishlist.admin.columns.reachable'); ?></th>
                    <th><?= lang('Wishlist.admin.columns.lastSaved'); ?></th>
                    <th class="w-1"><span class="visually-hidden"><?= lang('App.admin.actions'); ?></span></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $index => $row): ?>
                    <?php $offerUrl = url_to('admin-wishlist-offer', $row['product_id']); ?>
                    <tr data-wishlist-row="<?= $row['product_id']; ?>">
                        <td class="text-secondary"><?= $offset + $index + 1; ?></td>
                        <td>
                            <?php if ($canEdit): ?>
                                <a href="<?= url_to('admin-catalog-product-edit', $row['product_id']); ?>"><?= esc($row['name']); ?></a>
                            <?php else: ?>
                                <?= esc($row['name']); ?>
                            <?php endif; ?>
                            <?php if ($row['sku'] !== null): ?>
                                <div class="text-secondary small"><?= esc($row['sku']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-bold"><?= $row['lists']; ?></td>
                        <td class="text-end"><?= $row['members']; ?></td>
                        <td class="text-end"><?= $row['guests']; ?></td>
                        <td class="text-end"><?= $row['reachable']; ?></td>
                        <td class="text-secondary"><?= $row['last_saved'] === null ? '—' : esc(Time::parse($row['last_saved'])->toLocalizedString(lang('App.formats.date'))); ?></td>
                        <td>
                            <?php if ($canOffer): ?>
                                <a href="<?= $offerUrl; ?>" class="btn btn-sm text-nowrap" hx-get="<?= $offerUrl; ?>" hx-target="#wishlist-offer-<?= $row['product_id']; ?>" hx-swap="outerHTML">
                                    <?= icon('discount'); ?><?= lang('Wishlist.admin.offerButton'); ?>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr id="wishlist-offer-<?= $row['product_id']; ?>" hidden></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div class="card-footer d-flex align-items-center">
        <p class="m-0 text-secondary"><?= lang('Wishlist.admin.total', [$total]); ?></p>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
    </div>
</div>
