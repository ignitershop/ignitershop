<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.register'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-6 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.register')); ?></h1>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('register')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <div>
        <label for="register-email" class="block text-sm font-medium text-stone-700"><?= esc(lang('Users.emailLabel')); ?></label>
        <input type="email" id="register-email" name="email" inputmode="email" autocomplete="email" required
            value="<?= esc(old('email') ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.email'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <div>
        <label for="register-username" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.username')); ?></label>
        <input type="text" id="register-username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required
            value="<?= esc(old('username') ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.username'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <div>
        <label for="register-password" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.password')); ?></label>
        <input type="password" id="register-password" name="password" autocomplete="new-password" required
            minlength="<?= esc((string) setting('Auth.minimumPasswordLength')); ?>"
            aria-describedby="register-password-hint"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
        <p id="register-password-hint" class="mt-1 text-xs text-stone-500"><?= esc(lang('Auth.errorPasswordLength', [setting('Auth.minimumPasswordLength')])); ?></p>
    </div>

    <div>
        <label for="register-password-confirm" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.passwordConfirm')); ?></label>
        <input type="password" id="register-password-confirm" name="password_confirm" autocomplete="new-password" required
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Auth.register')); ?>
    </button>
</form>

<p class="mt-6 text-center text-sm text-stone-600">
    <?= esc(lang('Auth.haveAccount')); ?>
    <a href="<?= esc(url_to('login')); ?>" class="font-medium text-stone-900 underline underline-offset-2 hover:text-stone-600"><?= esc(lang('Auth.login')); ?></a>
</p>
<?= $this->endSection(); ?>
