<?php

use IgniterShop\Users\Models\UserModel;

$devUsers = model(UserModel::class)->findDevUsers();
?>
<?php if ($devUsers !== []) : ?>
<div class="mt-8 border-t border-dashed border-amber-300 pt-6">
    <p class="mb-3 text-center text-xs font-medium uppercase tracking-wide text-amber-700"><?= esc(lang('Users.devLogin.title')); ?></p>
    <div class="grid gap-2">
        <?php foreach ($devUsers as $devUser) : ?>
        <form action="<?= esc(url_to('dev-login', $devUser->id)); ?>" method="post">
            <?= csrf_field(); ?>
            <button type="submit" class="flex w-full items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-stone-800 hover:bg-amber-100">
                <span class="font-medium"><?= esc($devUser->username); ?></span>
                <span class="text-xs text-stone-500"><?= esc(implode(', ', $devUser->getGroups())); ?></span>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
