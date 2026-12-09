<?php

/**
 * @var array<string, string> $groups
 */
$errors = session('errors');
$errors = is_array($errors) ? $errors : [];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Users.staff.new'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-staff'); ?>"><?= lang('Users.staff.title'); ?></a></div>
        <h2 class="page-title"><?= lang('Users.staff.new'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <form method="post" action="<?= url_to('admin-staff-create'); ?>" class="card" novalidate>
            <?= csrf_field(); ?>
            <div class="card-body">
                <p class="text-secondary"><?= lang('Users.staff.newIntro'); ?></p>
                <div class="mb-3">
                    <label class="form-label required" for="staff-email"><?= lang('Users.staff.email'); ?></label>
                    <input type="email" name="email" id="staff-email"<?= field_aria('staff-email', false, isset($errors['email'])); ?> required maxlength="254" autocomplete="off"
                           class="form-control<?= isset($errors['email']) ? ' is-invalid' : ''; ?>"
                           value="<?= esc((string) old('email'), 'attr'); ?>" placeholder="<?= esc(lang('Users.placeholders.staffEmail'), 'attr'); ?>">
                    <?php if (isset($errors['email'])): ?>
                        <div class="invalid-feedback" id="staff-email-error"><?= esc($errors['email']); ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label required" for="staff-group"><?= lang('Users.staff.group'); ?></label>
                    <select name="group" id="staff-group"<?= field_aria('staff-group', false, isset($errors['group'])); ?> class="form-select<?= isset($errors['group']) ? ' is-invalid' : ''; ?>">
                        <?php foreach ($groups as $group => $title): ?>
                            <option value="<?= esc($group, 'attr'); ?>"<?= old('group', 'admin') === $group ? ' selected' : ''; ?>><?= esc($title); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['group'])): ?>
                        <div class="invalid-feedback" id="staff-group-error"><?= esc($errors['group']); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary"><?= lang('Users.staff.sendInvite'); ?></button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', isset($errors['email']) || isset($errors['group'])); // shown above, so the layout adds no error toast ?>
