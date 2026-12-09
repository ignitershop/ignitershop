<?php

/**
 * @var list<array{id: int, email: string, username: string, group: string, isBanned: bool, forcedReset: bool, lastActive: string|null, isSelf: bool}> $rows
 * @var array<string, string>                                                                                                                         $groups
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Users.staff.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
                <h2 class="page-title"><?= lang('Users.staff.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-staff-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Users.staff.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($rows === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'users-group', 'title' => lang('Users.staff.empty'), 'action' => ['url' => url_to('admin-staff-new'), 'label' => lang('Users.staff.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Users.staff.email'); ?></th>
                            <th><?= lang('Users.staff.group'); ?></th>
                            <th><?= lang('Users.staff.status'); ?></th>
                            <th><?= lang('Users.staff.lastActive'); ?></th>
                            <th class="w-1"><?= lang('Users.staff.actions'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <?= esc($row['email']); ?>
                                    <?php if ($row['isSelf']): ?>
                                        <span class="text-secondary">(<?= lang('Users.staff.you'); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['isSelf']): ?>
                                        <?= esc($groups[$row['group']] ?? $row['group']); ?>
                                    <?php else: ?>
                                        <form method="post" action="<?= url_to('admin-staff-group', $row['id']); ?>" class="d-flex gap-2"
                                              hx-confirm="<?= esc(lang('Users.staff.changeGroupConfirm'), 'attr'); ?>" data-confirm-tone="primary" data-confirm-label="<?= esc(lang('Users.staff.changeGroup'), 'attr'); ?>">
                                            <?= csrf_field(); ?>
                                            <label class="visually-hidden" for="staff-group-<?= $row['id']; ?>"><?= lang('Users.staff.group'); ?></label>
                                            <select name="group" id="staff-group-<?= $row['id']; ?>" class="form-select form-select-sm">
                                                <?php foreach ($groups as $group => $title): ?>
                                                    <option value="<?= esc($group, 'attr'); ?>"<?= $group === $row['group'] ? ' selected' : ''; ?>><?= esc($title); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm"><?= lang('Users.staff.changeGroup'); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['isBanned']): ?>
                                        <span class="badge bg-red-lt"><?= lang('Users.staff.inactive'); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-green-lt"><?= lang('Users.staff.active'); ?></span>
                                    <?php endif; ?>
                                    <?php if ($row['forcedReset']): ?>
                                        <span class="badge bg-yellow-lt"><?= lang('Users.staff.resetPending'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['lastActive'] === null ? esc(lang('Users.staff.never')) : esc($row['lastActive']); ?></td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <?php if (! $row['isSelf']): ?>
                                            <?php if ($row['isBanned']): ?>
                                                <form method="post" action="<?= url_to('admin-staff-activate', $row['id']); ?>">
                                                    <?= csrf_field(); ?>
                                                    <button type="submit" class="btn btn-sm btn-success"><?= lang('Users.staff.activate'); ?></button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="<?= url_to('admin-staff-deactivate', $row['id']); ?>"
                                                      hx-boost="true" hx-confirm="<?= esc(lang('Users.staff.deactivateConfirm'), 'attr'); ?>">
                                                    <?= csrf_field(); ?>
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><?= lang('Users.staff.deactivate'); ?></button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (! $row['forcedReset']): ?>
                                            <form method="post" action="<?= url_to('admin-staff-force-reset', $row['id']); ?>"
                                                  hx-boost="true" hx-confirm="<?= esc(lang('Users.staff.forceResetConfirm'), 'attr'); ?>">
                                                <?= csrf_field(); ?>
                                                <button type="submit" class="btn btn-sm"><?= lang('Users.staff.forceReset'); ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
