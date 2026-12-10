<?= $this->extend(config('Auth')->views['layout']); ?>

<?= $this->section('title'); ?><?= lang('Auth.useMagicLink'); ?><?= $this->endSection(); ?>

<?= $this->section('content'); ?>
<h1 class="mb-6 text-4xl sm:text-5xl tracking-tight"><?= esc(lang('Auth.useMagicLink')); ?></h1>

<?= $this->include('IgniterShop\Users\Views\Shop\Auth\_messages'); ?>

<form action="<?= esc(url_to('magic-link')); ?>" method="post" class="space-y-5">
    <?= csrf_field(); ?>

    <div>
        <label for="magic-link-email" class="block text-sm font-medium text-stone-700"><?= esc(lang('Users.emailLabel')); ?></label>
        <input type="email" id="magic-link-email" name="email" inputmode="email" autocomplete="email" required
            value="<?= esc(old('email', auth()->user()->email ?? null) ?? ''); ?>" placeholder="<?= esc(lang('Users.placeholders.email'), 'attr'); ?>"
            class="mt-1 block w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-base text-stone-900 shadow-sm focus:border-stone-900 focus:ring-2 focus:ring-stone-900/20 focus:outline-none">
    </div>

    <button type="submit" class="btn btn-primary w-full">
        <?= esc(lang('Auth.send')); ?>
    </button>
</form>

<p class="mt-6 text-center text-sm">
    <a href="<?= esc(url_to('login')); ?>" class="font-medium text-stone-900 underline underline-offset-2 hover:text-stone-600"><?= esc(lang('Auth.backToLogin')); ?></a>
</p>
<?= $this->endSection(); ?>
