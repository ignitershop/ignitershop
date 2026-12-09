<?php
/**
 * The withdrawals list. Rendered inside the page and returned alone to
 * htmx after a filter or an inline status change; every form carries a
 * fresh CSRF token, so the whole list is swapped.
 *
 * @var list<\IgniterShop\Returns\Entities\Withdrawal> $withdrawals
 * @var int                                        $total
 * @var int                                        $page
 * @var int                                        $pageCount
 * @var string                                     $status
 * @var string|null                                $message
 * @var array<string, string>                      $errors
 */
$pageUrl = static fn (int $number): string => url_to('admin-withdrawals') . '?' . http_build_query(array_filter(
    ['status' => $status, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<div id="withdrawals-table">
    <?php if ($message !== null) : ?>
        <div class="alert alert-success m-3" role="status"><?= esc($message); ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $error) : ?>
        <div class="alert alert-danger m-3" role="alert"><?= esc($error); ?></div>
    <?php endforeach; ?>

    <?php if ($withdrawals === []) : ?>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'arrow-back-up', 'title' => lang('Returns.admin.empty'), 'filtered' => $status !== '', 'clearUrl' => url_to('admin-withdrawals')], ['saveData' => false]); ?>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                <tr>
                    <th><?= lang('Returns.fields.submittedAt'); ?></th>
                    <th><?= lang('Returns.fields.order'); ?></th>
                    <th><?= lang('Returns.fields.customer'); ?></th>
                    <th class="text-end"><?= lang('Returns.fields.value'); ?></th>
                    <th><?= lang('Returns.fields.status'); ?></th>
                    <th><?= lang('Returns.admin.changeStatus'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($withdrawals as $withdrawal) : ?>
                    <?php $next = $withdrawal->status()->next(); ?>
                    <tr data-withdrawal="<?= esc((string) $withdrawal->id, 'attr'); ?>">
                        <td><a href="<?= url_to('admin-withdrawal-show', $withdrawal->id); ?>"><?= esc($withdrawal->submitted_at->toLocalizedString(lang('App.formats.dateTime'))); ?></a></td>
                        <td><a href="<?= url_to('admin-order-show', $withdrawal->order_id); ?>"><?= esc((string) ($withdrawal->order_number ?? '')); ?></a></td>
                        <td><?= esc($withdrawal->name); ?><div class="text-secondary"><?= esc($withdrawal->email); ?></div></td>
                        <td class="text-end"><?= esc(format_money($withdrawal->itemsTotal())); ?></td>
                        <td><span class="badge <?= esc($withdrawal->status()->badge(), 'attr'); ?>"><?= esc($withdrawal->status()->label()); ?></span></td>
                        <td>
                            <?php if ($next !== []) : ?>
                                <form method="post" action="<?= url_to('admin-withdrawal-status', $withdrawal->id); ?>" class="d-flex gap-1"
                                      hx-post="<?= url_to('admin-withdrawal-status', $withdrawal->id); ?>" hx-target="#withdrawals-table" hx-swap="outerHTML">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="list_status" value="<?= esc($status, 'attr'); ?>">
                                    <input type="hidden" name="list_page" value="<?= esc((string) $page, 'attr'); ?>">
                                    <select name="status" class="form-select form-select-sm" aria-label="<?= esc(lang('Returns.fields.status'), 'attr'); ?>">
                                        <?php foreach ($next as $case) : ?>
                                            <option value="<?= esc($case->value, 'attr'); ?>"><?= esc($case->label()); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="resolution" maxlength="2000" class="form-control form-control-sm" placeholder="<?= esc(lang('Returns.fields.note'), 'attr'); ?>" aria-label="<?= esc(lang('Returns.fields.note'), 'attr'); ?>">
                                    <button type="submit" class="btn btn-sm"><?= lang('Returns.admin.save'); ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div class="card-footer d-flex align-items-center">
        <p class="m-0 text-secondary"><?= lang('Returns.admin.total', [$total]); ?></p>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
    </div>
</div>
