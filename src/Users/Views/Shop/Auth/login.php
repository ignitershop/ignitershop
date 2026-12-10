<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.login'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-6 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.login')); ?></h1>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('login')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <div>
        <label for="login-email" class="block text-sm font-medium text-stone-700"><?= esc(lang('Users.emailLabel')); ?></label>
        <input type="email" id="login-email" name="email" inputmode="email" autocomplete="email" required
            value="<?= esc(old('email') ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.email'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <div>
        <label for="login-password" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.password')); ?></label>
        <input type="password" id="login-password" name="password" autocomplete="current-password" required
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <?php if (setting('Auth.sessionConfig')['allowRemembering']) : ?>
        <div class="flex items-center gap-2">
            <input type="checkbox" id="login-remember" name="remember" value="1"
                class="size-4 rounded border-stone-300 accent-stone-900"<?= old('remember') !== null ? ' checked' : ''; ?>>
            <label for="login-remember" class="text-sm text-stone-700"><?= esc(lang('Auth.rememberMe')); ?></label>
        </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Auth.login')); ?>
    </button>
</form>

<div class="mt-6 space-y-2 text-center text-sm text-stone-600">
    <?php if (setting('Auth.allowMagicLinkLogins')) : ?>
        <p>
            <?= esc(lang('Auth.forgotPassword')); ?>
            <a href="<?= esc(url_to('magic-link')); ?>" class="font-medium text-stone-900 underline underline-offset-2 hover:text-stone-600"><?= esc(lang('Auth.useMagicLink')); ?></a>
        </p>
    <?php endif; ?>

    <?php if (setting('Auth.allowRegistration')) : ?>
        <p>
            <?= esc(lang('Auth.needAccount')); ?>
            <a href="<?= esc(url_to('register')); ?>" class="font-medium text-stone-900 underline underline-offset-2 hover:text-stone-600"><?= esc(lang('Auth.register')); ?></a>
        </p>
    <?php endif; ?>
</div>

<?php if (dev_login_enabled()) : ?>
<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_dev_login'); ?>
<?php endif; ?>
<?= $this->endSection(); ?>
