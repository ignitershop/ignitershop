<?php

use IgniterShop\Catalog\Entities\Option;

/**
 * @var Option|null                $option
 * @var string                     $name
 * @var array<string, mixed>       $form
 * @var array<string, string>      $errors
 * @var list<string>               $locales
 * @var list<array<string, mixed>> $values
 * @var string                     $action
 */
$input = 'IgniterShop\Catalog\Views\Admin\partials\input';
$plain = ['saveData' => false];
$title = $option === null ? lang('Catalog.admin.options.new') : $name;
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-catalog-options'); ?>"><?= lang('Catalog.admin.options.title'); ?></a></div>
                <h2 class="page-title"><?= esc($title); ?></h2>
            </div>
            <?php if ($option !== null && $values === []): ?>
                <div class="col-auto ms-auto">
                    <form method="post" action="<?= url_to('admin-catalog-option-delete', $option->id); ?>"
                          hx-boost="true" hx-confirm="<?= esc(lang('Catalog.admin.options.deleteConfirm'), 'attr'); ?>">
                        <?= csrf_field(); ?>
                        <button type="submit" class="btn btn-outline-danger"><?= lang('Catalog.admin.delete'); ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?= view('IgniterShop\Catalog\Views\Admin\partials\errors', ['errors' => $errors], $plain); ?>
        <div class="row">
            <div class="col-lg-6">
                <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate>
                    <?= csrf_field(); ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <?= view($input, ['name' => 'code', 'label' => lang('Catalog.fields.code'), 'value' => (string) ($form['code'] ?? ''), 'errors' => $errors, 'required' => true, 'hint' => lang('Catalog.admin.codeHint'), 'placeholder' => lang('Catalog.placeholders.optionCode')], $plain); ?>
                            <?= view($input, ['name' => 'position', 'label' => lang('Catalog.fields.position'), 'value' => (string) ($form['position'] ?? ''), 'errors' => $errors, 'type' => 'number'], $plain); ?>
                        </div>
                    </div>
                    <?= view('IgniterShop\Catalog\Views\Admin\partials\translations', [
                        'locales' => $locales,
                        'form'    => $form,
                        'errors'  => $errors,
                        'fields'  => ['name' => 'text'],
                        'placeholders' => ['name' => lang('Catalog.placeholders.optionName')],
                    ], $plain); ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><?= lang('Catalog.admin.save'); ?></button>
                        <a href="<?= url_to('admin-catalog-options'); ?>" class="btn btn-link"><?= lang('Catalog.admin.cancel'); ?></a>
                    </div>
                </form>
            </div>
            <?php if ($option !== null): ?>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Catalog.admin.optionValues.title'); ?></h3>
                            <div class="card-actions">
                                <a href="<?= url_to('admin-catalog-option-value-new', $option->id); ?>" class="btn btn-primary btn-sm"><?= lang('Catalog.admin.optionValues.new'); ?></a>
                            </div>
                        </div>
                        <?php if ($values === []): ?>
                            <div class="card-body text-secondary"><?= lang('Catalog.admin.optionValues.empty'); ?></div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                    <tr>
                                        <th><?= lang('Catalog.fields.name'); ?></th>
                                        <th><?= lang('Catalog.fields.code'); ?></th>
                                        <th class="text-end"><?= lang('Catalog.fields.position'); ?></th>
                                        <th><span class="visually-hidden"><?= lang('App.admin.actions'); ?></span></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($values as $value): ?>
                                        <tr>
                                            <td><a href="<?= url_to('admin-catalog-option-value-edit', $option->id, $value['id']); ?>"><?= esc($value['name']); ?></a></td>
                                            <td><code><?= esc($value['code']); ?></code></td>
                                            <td class="text-end"><?= esc((string) $value['position']); ?></td>
                                            <td class="text-end">
                                                <form method="post" action="<?= url_to('admin-catalog-option-value-delete', $option->id, $value['id']); ?>"
                                                      hx-boost="true" hx-confirm="<?= esc(lang('Catalog.admin.optionValues.deleteConfirm'), 'attr'); ?>">
                                                    <?= csrf_field(); ?>
                                                    <button type="submit" class="btn btn-sm btn-ghost-danger"><?= lang('Catalog.admin.delete'); ?></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
