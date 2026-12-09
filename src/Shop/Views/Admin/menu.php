<?php

/**
 * Settings › Menu: one row per header link. Rows without a text are
 * dropped, the order of the rows is the order in the header.
 *
 * @var list<array{label: string, url: string, side: string, categories: bool}> $rows
 * @var array<string, string>                                                   $errors "items.0.url" => message
 */
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Shop.menuAdmin.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Shop.menuAdmin.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Shop.menuAdmin.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Shop.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-menu-settings-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                            <tr>
                                <th class="w-1">#</th>
                                <th><?= lang('Shop.menuAdmin.fields.label'); ?></th>
                                <th><?= lang('Shop.menuAdmin.fields.url'); ?></th>
                                <th><?= lang('Shop.menuAdmin.fields.side'); ?></th>
                                <th><?= lang('Shop.menuAdmin.fields.categories'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $index => $row): ?>
                                <?php $labelError = $errors['items.' . $index . '.label'] ?? null; ?>
                                <?php $urlError   = $errors['items.' . $index . '.url'] ?? null; ?>
                                <tr>
                                    <td class="text-secondary"><?= $index + 1; ?></td>
                                    <td>
                                        <input type="text" class="form-control<?= $labelError !== null ? ' is-invalid' : ''; ?>" name="items[<?= $index; ?>][label]"<?= field_aria('menu-' . $index . '-label', false, $labelError !== null); ?> value="<?= esc($row['label'], 'attr'); ?>" maxlength="40"
                                               placeholder="<?= esc(lang('Shop.menuAdmin.placeholders.label'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.menuAdmin.row', [$index + 1]) . ': ' . lang('Shop.menuAdmin.fields.label'), 'attr'); ?>">
                                        <?php if ($labelError !== null): ?><div class="invalid-feedback d-block" id="menu-<?= $index; ?>-label-error"><?= esc($labelError); ?></div><?php endif; ?>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control font-monospace<?= $urlError !== null ? ' is-invalid' : ''; ?>" name="items[<?= $index; ?>][url]"<?= field_aria('menu-' . $index . '-url', false, $urlError !== null); ?> value="<?= esc($row['url'], 'attr'); ?>" maxlength="255" spellcheck="false"
                                               placeholder="<?= esc(lang('Shop.menuAdmin.placeholders.url'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.menuAdmin.row', [$index + 1]) . ': ' . lang('Shop.menuAdmin.fields.url'), 'attr'); ?>">
                                        <?php if ($urlError !== null): ?><div class="invalid-feedback d-block" id="menu-<?= $index; ?>-url-error"><?= esc($urlError); ?></div><?php endif; ?>
                                    </td>
                                    <td>
                                        <select class="form-select" name="items[<?= $index; ?>][side]" aria-label="<?= esc(lang('Shop.menuAdmin.row', [$index + 1]) . ': ' . lang('Shop.menuAdmin.fields.side'), 'attr'); ?>">
                                            <option value="left"<?= $row['side'] === 'right' ? '' : ' selected'; ?>><?= lang('Shop.menuAdmin.left'); ?></option>
                                            <option value="right"<?= $row['side'] === 'right' ? ' selected' : ''; ?>><?= lang('Shop.menuAdmin.right'); ?></option>
                                        </select>
                                    </td>
                                    <td>
                                        <label class="form-check form-switch m-0">
                                            <input type="checkbox" class="form-check-input" name="items[<?= $index; ?>][categories]" value="1"<?= $row['categories'] ? ' checked' : ''; ?>
                                                   aria-label="<?= esc(lang('Shop.menuAdmin.row', [$index + 1]) . ': ' . lang('Shop.menuAdmin.fields.categories'), 'attr'); ?>">
                                        </label>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer text-secondary small"><?= lang('Shop.menuAdmin.hint'); ?></div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Shop.admin.save'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
