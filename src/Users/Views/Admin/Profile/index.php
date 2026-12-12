<?php

/**
 * @var string                                                                                  $email
 * @var string                                                                                  $group
 * @var list<\CodeIgniter\Shield\Entities\Login|object{date: string, ip_address: string, success: bool|int|string}> $logins
 */
$errors = session('errors');
$errors = is_array($errors) ? $errors : [];
$shown  = array_intersect(['current_password', 'password', 'password_confirm'], array_keys($errors)) !== [];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Users.profile.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <h2 class="page-title"><?= lang('Users.profile.title'); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <div class="col-lg-6">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title"><?= lang('Users.profile.account'); ?></h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="profile-email"><?= lang('Users.profile.email'); ?></label>
                            <input type="email" id="profile-email" class="form-control" value="<?= esc($email, 'attr'); ?>" readonly>
                            <div class="form-hint"><?= lang('Users.profile.emailNote'); ?></div>
                        </div>
                        <div class="mb-0">
                            <span class="form-label d-block"><?= lang('Users.staff.group'); ?></span>
                            <?= esc($group); ?>
                        </div>
                    </div>
                </div>

                <form method="post" action="<?= url_to('admin-profile-password'); ?>" class="card" novalidate>
                    <?= csrf_field(); ?>
                    <div class="card-header"><h3 class="card-title"><?= lang('Users.profile.passwordTitle'); ?></h3></div>
                    <div class="card-body">
                        <?php foreach (['current_password' => ['currentPassword', 'current-password'], 'password' => ['newPassword', 'new-password'], 'password_confirm' => ['confirmPassword', 'new-password']] as $name => [$label, $autocomplete]): ?>
                            <div class="mb-3">
                                <label class="form-label required" for="profile-<?= $name; ?>"><?= lang('Users.profile.' . $label); ?></label>
                                <input type="password" name="<?= $name; ?>" id="profile-<?= $name; ?>"<?= field_aria('profile-' . $name, false, isset($errors[$name])); ?> required autocomplete="<?= $autocomplete; ?>"
                                       class="form-control<?= isset($errors[$name]) ? ' is-invalid' : ''; ?>">
                                <?php if (isset($errors[$name])): ?>
                                    <div class="invalid-feedback" id="profile-<?= $name; ?>-error"><?= esc($errors[$name]); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary"><?= lang('Users.profile.changePassword'); ?></button>
                    </div>
                </form>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h3 class="card-title"><?= lang('Users.profile.logins'); ?></h3></div>
                    <?php if ($logins === []): ?>
                        <div class="card-body text-secondary"><?= lang('Users.profile.noLogins'); ?></div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead>
                                <tr>
                                    <th><?= lang('Users.emailDetails.date'); ?></th>
                                    <th><?= lang('Users.emailDetails.ip'); ?></th>
                                    <th><?= lang('Users.staff.status'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($logins as $login): ?>
                                    <tr>
                                        <td><?= esc((string) $login->date); ?></td>
                                        <td><?= esc((string) $login->ip_address); ?></td>
                                        <td><?= (bool) $login->success ? lang('Users.profile.loginOk') : '<span class="text-danger">' . lang('Users.profile.loginFailed') . '</span>'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $shown); // shown above, so the layout adds no error toast ?>
