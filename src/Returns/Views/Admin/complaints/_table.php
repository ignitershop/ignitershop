<?php
/**
 * The complaint register. Rendered inside the page and returned alone to
 * htmx after a filter or an inline status change; every form carries a
 * fresh CSRF token, so the whole list is swapped.
 *
 * @var list<\IgniterShop\Returns\Entities\Complaint> $complaints
 * @var int                                       $total
 * @var int                                       $page
 * @var int                                       $pageCount
 * @var string                                    $status
 * @var string                                    $q
 * @var string|null                               $message
 * @var array<string, string>                     $errors
 */
$pageUrl = static fn (int $number): string => url_to('admin-complaints') . '?' . http_build_query(array_filter(
    ['status' => $status, 'q' => $q, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<div id="complaints-table">
    <?php if ($message !== null) : ?>
        <div class="alert alert-success m-3" role="status"><?= esc($message); ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $error) : ?>
        <div class="alert alert-danger m-3" role="alert"><?= esc($error); ?></div>
    <?php endforeach; ?>

    <?php if ($complaints === []) : ?>
        <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'message-report', 'title' => lang('Returns.admin.empty'), 'filtered' => $q !== '' || $status !== '', 'clearUrl' => url_to('admin-complaints')], ['saveData' => false]); ?>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                <tr>
                    <th><?= lang('Returns.fields.number'); ?></th>
                    <th><?= lang('Returns.fields.order'); ?></th>
                    <th><?= lang('Returns.fields.item'); ?></th>
                    <th><?= lang('Returns.fields.dueAt'); ?></th>
                    <th><?= lang('Returns.fields.status'); ?></th>
                    <th><?= lang('Returns.admin.changeStatus'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($complaints as $complaint) : ?>
                    <?php $next = $complaint->status()->next(); ?>
                    <tr data-complaint="<?= esc((string) $complaint->id, 'attr'); ?>">
                        <td><a href="<?= url_to('admin-complaint-show', $complaint->id); ?>"><?= esc($complaint->number); ?></a><div class="text-secondary"><?= esc($complaint->submitted_at->toLocalizedString(lang('App.formats.date'))); ?></div></td>
                        <td><a href="<?= url_to('admin-order-show', $complaint->order_id); ?>"><?= esc((string) ($complaint->order_number ?? '')); ?></a></td>
                        <td><?= esc($complaint->item_name); ?><div class="text-secondary"><?= esc($complaint->desiredResolution()->label()); ?></div></td>
                        <td<?= $complaint->isOverdue() ? ' class="text-danger"' : ''; ?>><?= esc($complaint->due_at->toLocalizedString(lang('App.formats.date'))); ?></td>
                        <td><span class="badge <?= esc($complaint->status()->badge(), 'attr'); ?>"><?= esc($complaint->status()->label()); ?></span></td>
                        <td>
                            <?php if ($next !== []) : ?>
                                <form method="post" action="<?= url_to('admin-complaint-status', $complaint->id); ?>" class="d-flex gap-1"
                                      hx-post="<?= url_to('admin-complaint-status', $complaint->id); ?>" hx-target="#complaints-table" hx-swap="outerHTML">
                                    <?= csrf_field(); ?>
                                    <input type="hidden" name="list_status" value="<?= esc($status, 'attr'); ?>">
                                    <input type="hidden" name="list_q" value="<?= esc($q, 'attr'); ?>">
                                    <input type="hidden" name="list_page" value="<?= esc((string) $page, 'attr'); ?>">
                                    <select name="status" class="form-select form-select-sm" aria-label="<?= esc(lang('Returns.fields.status'), 'attr'); ?>">
                                        <?php foreach ($next as $case) : ?>
                                            <option value="<?= esc($case->value, 'attr'); ?>"><?= esc($case->label()); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="resolution" maxlength="2000" class="form-control form-control-sm" placeholder="<?= esc(lang('Returns.fields.resolution'), 'attr'); ?>" aria-label="<?= esc(lang('Returns.fields.resolution'), 'attr'); ?>">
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
