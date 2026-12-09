<?php

/**
 * The customer list with its pager; swapped into #customers-table by htmx.
 *
 * @var list<\IgniterShop\Customers\Entities\Customer>                               $customers
 * @var list<array{label: string, class: string, values: array<int, string>}>     $columns   added by other domains (Config\Customers::$listColumns)
 * @var int                                                                      $total
 * @var int                                                                      $page
 * @var int                                                                      $pageCount
 * @var array{q: string, account: string, consent: string, anonymised: string}   $filters
 */
$pageUrl = static fn (int $number): string => url_to('admin-customers') . '?' . http_build_query(array_filter(
    [...$filters, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?php if ($customers === []): ?>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'users', 'title' => lang('Customers.admin.empty'), 'filtered' => implode('', $filters) !== '', 'clearUrl' => url_to('admin-customers')], ['saveData' => false]); ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
            <tr>
                <th><?= lang('Customers.admin.columns.customer'); ?></th>
                <th><?= lang('Customers.fields.company_name'); ?></th>
                <th><?= lang('Customers.admin.columns.account'); ?></th>
                <th><?= lang('Customers.admin.columns.consent'); ?></th>
                <?php foreach ($columns as $column): ?>
                    <th<?= $column['class'] === '' ? '' : ' class="' . esc($column['class'], 'attr') . '"'; ?>><?= esc($column['label']); ?></th>
                <?php endforeach; ?>
                <th><?= lang('Customers.admin.columns.created'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($customers as $customer): ?>
                <tr>
                    <td>
                        <a href="<?= url_to('admin-customer-show', $customer->id); ?>"><?= esc($customer->getFullName() !== '' ? $customer->getFullName() : $customer->email); ?></a>
                        <div class="text-secondary"><?= esc($customer->email); ?></div>
                        <?php if ($customer->isAnonymised()): ?>
                            <span class="badge bg-secondary-lt"><?= lang('Customers.admin.anonymisedBadge'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= esc($customer->company_name ?? ''); ?>
                        <?php if ($customer->company_id !== null): ?>
                            <div class="text-secondary"><?= lang('Customers.fields.company_id'); ?> <?= esc($customer->company_id); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $customer->isGuest() ? lang('Customers.admin.guest') : lang('Customers.admin.registered'); ?></td>
                    <td><?= $customer->hasMarketingConsent() ? esc($customer->marketing_consent_at->toLocalizedString(lang('App.formats.date'))) : '—'; ?></td>
                    <?php foreach ($columns as $column): ?>
                        <td<?= $column['class'] === '' ? '' : ' class="' . esc($column['class'], 'attr') . '"'; ?>><?= esc($column['values'][(int) $customer->id] ?? ''); ?></td>
                    <?php endforeach; ?>
                    <td><?= $customer->created_at === null ? '' : esc($customer->created_at->toLocalizedString(lang('App.formats.date'))); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<div class="card-footer d-flex align-items-center">
    <p class="m-0 text-secondary"><?= lang('Customers.admin.total', [$total]); ?></p>
    <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => '#customers-table'], ['saveData' => false]); ?>
</div>
