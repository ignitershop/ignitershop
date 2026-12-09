<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.emailActivateTitle'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-2 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.emailActivateTitle')); ?></h1>
<p class="mb-6 text-sm text-stone-600"><?= esc(lang('Auth.emailActivateBody')); ?></p>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('auth-action-verify')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <div>
        <label for="email-activate-token" class="block text-sm font-medium text-stone-700"><?= esc(lang('Auth.token')); ?></label>
        <input type="text" id="email-activate-token" name="token" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" maxlength="6" required
            value="<?= esc(old('token') ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.token'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-center font-mono text-lg tracking-[0.5em] text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Auth.send')); ?>
    </button>
</form>
<?= $this->endSection(); ?>
