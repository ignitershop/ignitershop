<?php

/**
 * Settings › E-mail.
 *
 * @var array<string, bool|int|string>                         $values
 * @var array<string, string>                                  $errors
 * @var array<string, IgniterShop\Mail\Contracts\MailProviderInterface> $providers
 * @var list<string>                                           $senderFields
 * @var bool                                                   $keyAvailable
 * @var string                                                 $testRecipient
 * @var array{email: string, name: string}                     $defaultSender
 */
$senderHints = [
    'fromEmail' => lang('Mail.hints.fromEmail', [$defaultSender['email'] === '' ? '–' : $defaultSender['email']]),
    'fromName'  => lang('Mail.hints.fromName', [$defaultSender['name']]),
    'replyTo'   => lang('Mail.hints.replyTo'),
];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= lang('Mail.title'); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><?= lang('Admin.menu.settings'); ?></div>
        <h2 class="page-title"><?= lang('Mail.title'); ?></h2>
        <div class="text-secondary mt-1"><?= lang('Mail.intro'); ?></div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Mail.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if (! $keyAvailable): ?>
            <div class="alert alert-warning" role="alert"><?= lang('Mail.noKeyWarning'); ?></div>
        <?php endif; ?>
        <form method="post" action="<?= url_to('admin-mail-update'); ?>" novalidate>
            <?= csrf_field(); ?>
            <div class="row row-cards">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Mail.groups.connection'); ?></h3>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label required" for="mail-provider"><?= lang('Mail.fields.provider'); ?></label>
                                <select class="form-select<?= isset($errors['provider']) ? ' is-invalid' : ''; ?>" id="mail-provider" name="provider"
                                        hx-get="<?= url_to('admin-mail'); ?>" hx-trigger="change" hx-target="#mail-connection" hx-swap="outerHTML" hx-include="this">
                                    <?php foreach ($providers as $id => $option): ?>
                                        <option value="<?= esc($id, 'attr'); ?>"<?= $values['provider'] === $id ? ' selected' : ''; ?>><?= esc($option->label()); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?= $this->include('IgniterShop\Mail\Views\Admin\_connection'); ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Mail.groups.sender'); ?></h3>
                        </div>
                        <div class="card-body">
                            <?php foreach ($senderFields as $field): ?>
                                <?php
                                $id    = 'mail-' . $field;
                                $error = $errors[$field] ?? null;
                                ?>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= esc($id, 'attr'); ?>"><?= lang('Mail.fields.' . $field); ?></label>
                                    <input type="<?= $field === 'fromName' ? 'text' : 'email'; ?>" class="form-control<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>"<?= field_aria($id, true, $error !== null); ?> value="<?= esc((string) ($values[$field] ?? ''), 'attr'); ?>" placeholder="<?= esc(lang('Mail.placeholders.' . $field), 'attr'); ?>">
                                    <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= esc($senderHints[$field]); ?></small>
                                    <?php if ($error !== null): ?>
                                        <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><?= lang('Mail.save'); ?></button>
            </div>
        </form>

        <div class="card mt-4">
            <div class="card-header">
                <h3 class="card-title"><?= lang('Mail.test.title'); ?></h3>
            </div>
            <div class="card-body">
                <p class="text-secondary"><?= lang('Mail.test.hint'); ?></p>
                <form method="post" action="<?= url_to('admin-mail-test'); ?>" hx-post="<?= url_to('admin-mail-test'); ?>" hx-swap="none" class="row g-2 align-items-end" novalidate>
                    <?= csrf_field(); ?>
                    <div class="col-sm-8 col-lg-5">
                        <label class="form-label" for="mail-test-to"><?= lang('Mail.test.to'); ?></label>
                        <input type="email" class="form-control" id="mail-test-to" name="to" value="<?= esc($testRecipient, 'attr'); ?>" placeholder="<?= esc(lang('Mail.placeholders.testTo'), 'attr'); ?>" required>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn"><?= icon('send'); ?><?= lang('Mail.test.send'); ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
