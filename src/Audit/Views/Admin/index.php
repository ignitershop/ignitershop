<?php

use IgniterShop\Audit\Entities\AuditLog;

/**
 * @var list<AuditLog>                                                                                              $logs
 * @var int                                                                                                         $total
 * @var int                                                                                                         $page
 * @var int                                                                                                         $pageCount
 * @var array{user_id: int|null, subject_type: string, subject_id: int|null, date_from: string, date_to: string} $filters
 * @var list<string>                                                                                                $subjectTypes
 * @var array<int, string>                                                                                          $staff
 * @var array<int, string>                                                                                          $users
 */
$pageUrl = static fn (int $number): string => url_to('admin-audit') . '?' . http_build_query(array_filter(
    [...$filters, 'page' => $number > 1 ? $number : null],
    static fn ($value): bool => $value !== null && $value !== '',
));
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Audit.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
        <h2 class="page-title"><?= lang('Audit.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="get" action="<?= url_to('admin-audit'); ?>" class="row g-2">
                    <div class="col-md-3">
                        <select name="user_id" class="form-select" aria-label="<?= esc(lang('Audit.fields.user'), 'attr'); ?>">
                            <option value=""><?= lang('Audit.allUsers'); ?></option>
                            <?php foreach ($staff as $id => $email): ?>
                                <option value="<?= $id; ?>"<?= $id === $filters['user_id'] ? ' selected' : ''; ?>><?= esc($email); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="subject_type" class="form-select" aria-label="<?= esc(lang('Audit.fields.subject'), 'attr'); ?>">
                            <option value=""><?= lang('Audit.allSubjects'); ?></option>
                            <?php foreach ($subjectTypes as $type): ?>
                                <option value="<?= esc($type, 'attr'); ?>"<?= $type === $filters['subject_type'] ? ' selected' : ''; ?>><?= lang('Audit.subjects.' . $type); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <input type="number" name="subject_id" min="1" class="form-control" placeholder="<?= esc(lang('Audit.placeholders.subjectId'), 'attr'); ?>"
                               value="<?= esc((string) ($filters['subject_id'] ?? ''), 'attr'); ?>" aria-label="<?= esc(lang('Audit.fields.subjectId'), 'attr'); ?>">
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="date_from" class="form-control" value="<?= esc($filters['date_from'], 'attr'); ?>" aria-label="<?= esc(lang('Audit.fields.dateFrom'), 'attr'); ?>">
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="date_to" class="form-control" value="<?= esc($filters['date_to'], 'attr'); ?>" aria-label="<?= esc(lang('Audit.fields.dateTo'), 'attr'); ?>">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= lang('Audit.filter'); ?></button>
                    </div>
                </form>
            </div>
            <?php if ($logs === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'history', 'title' => lang('Audit.empty'), 'filtered' => implode('', array_map(strval(...), $filters)) !== '', 'clearUrl' => url_to('admin-audit')], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Audit.fields.date'); ?></th>
                            <th><?= lang('Audit.fields.user'); ?></th>
                            <th><?= lang('Audit.fields.action'); ?></th>
                            <th><?= lang('Audit.fields.subject'); ?></th>
                            <th><?= lang('Audit.fields.changes'); ?></th>
                            <th><?= lang('Audit.fields.ip'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="text-nowrap"><?= esc($log->created_at?->toLocalizedString(lang('App.formats.dateTimeSeconds')) ?? ''); ?></td>
                                <td><?= $log->user_id === null ? '<span class="text-secondary">' . lang('Audit.system') . '</span>' : esc($users[$log->user_id] ?? '#' . $log->user_id); ?></td>
                                <td><?= esc($log->actionLabel()); ?></td>
                                <td class="text-nowrap">
                                    <?php if ($log->subject_type !== null): ?>
                                        <?= esc(lang('Audit.subjects.' . $log->subject_type)); ?><?= $log->subject_id === null ? '' : ' #' . $log->subject_id; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($log->diff() !== []): ?>
                                        <table class="table table-sm mb-0">
                                            <?php foreach ($log->diff() as $row): ?>
                                                <tr>
                                                    <th class="fw-normal text-secondary"><?= esc($row['field']); ?></th>
                                                    <td><del class="text-danger"><?= esc($row['from']); ?></del></td>
                                                    <td><ins class="text-success"><?= esc($row['to']); ?></ins></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </table>
                                    <?php endif; ?>
                                </td>
                                <td class="text-secondary" title="<?= esc($log->user_agent ?? '', 'attr'); ?>"><?= esc($log->ip_address ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="card-footer d-flex align-items-center">
                <p class="m-0 text-secondary"><?= lang('Audit.total', [$total]); ?></p>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_pagination', ['page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => null], ['saveData' => false]); ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
