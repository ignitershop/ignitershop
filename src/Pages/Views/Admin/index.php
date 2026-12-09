<?php

/**
 * @var list<array<string, mixed>> $rows
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Pages.admin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= lang('Pages.admin.title'); ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <a href="<?= url_to('admin-page-new'); ?>" class="btn btn-primary"><?= icon('plus'); ?><?= lang('Pages.admin.new'); ?></a>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <?php if ($rows === []): ?>
                <?= view('IgniterShop\Core\Views\Layouts\Admin\_empty', ['icon' => 'file-text', 'title' => lang('Pages.admin.empty'), 'action' => ['url' => url_to('admin-page-new'), 'label' => lang('Pages.admin.new')]], ['saveData' => false]); ?>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                        <tr>
                            <th><?= lang('Pages.fields.title'); ?></th>
                            <th><?= lang('Pages.fields.slug'); ?></th>
                            <th><?= lang('Pages.fields.code'); ?></th>
                            <th><?= lang('Pages.admin.status'); ?></th>
                            <th><?= lang('Pages.fields.show_in_footer'); ?></th>
                            <th class="text-end"><?= lang('Pages.fields.position'); ?></th>
                            <th class="text-end"><?= lang('Pages.admin.version'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><a href="<?= url_to('admin-page-edit', $row['id']); ?>"><?= esc($row['title']); ?></a></td>
                                <td><code><?= esc($row['slug']); ?></code></td>
                                <td><?= $row['code'] === null ? '' : '<code>' . esc($row['code']) . '</code>'; ?></td>
                                <td>
                                    <?php if ($row['isPublished']): ?>
                                        <span class="badge bg-green-lt"><?= lang('Pages.admin.isPublished'); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-lt"><?= lang('Pages.admin.isDraft'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['showInFooter'] ? lang('Pages.admin.yes') : lang('Pages.admin.no'); ?></td>
                                <td class="text-end"><?= esc((string) $row['position']); ?></td>
                                <td class="text-end"><?= $row['version'] === null ? '—' : esc((string) $row['version']); ?></td>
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
