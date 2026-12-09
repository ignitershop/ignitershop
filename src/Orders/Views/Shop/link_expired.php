<?php

/**
 * A genuine order link past its expiry (OrderLinks::EXPIRED), and the
 * answer to "send me a new link". The answer is the same whether the
 * address matched the order or not.
 *
 * @var string      $publicId the order's public id, for the form
 * @var bool        $signIn   the order belongs to an account and nobody is signed in
 * @var bool        $sent     the request was taken (the neutral answer)
 * @var string|null $error    the e-mail field's error
 * @var string|null $notice   a message about the request (too many requests)
 * @var string      $email    the address typed in
 */
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Orders.link.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop max-w-2xl py-12" data-order-link-expired>
    <h1 class="font-display text-4xl sm:text-5xl"><?= esc(lang('Orders.link.title')); ?></h1>

    <?php if ($sent): ?>
        <div role="status" class="alert alert-success mt-6" data-order-link-sent><?= esc(lang('Orders.link.sent')); ?></div>
    <?php else: ?>
        <p class="mt-4"><?= esc(lang('Orders.link.body')); ?></p>

        <?php if ($notice !== null): ?>
            <div role="alert" class="alert alert-warning mt-6"><?= esc($notice); ?></div>
        <?php endif; ?>

        <?php if ($signIn): ?>
            <p class="mt-6"><a href="<?= esc(url_to('login'), 'attr'); ?>" class="btn btn-primary"><?= esc(lang('Orders.link.signIn')); ?></a></p>
        <?php endif; ?>

        <form method="post" action="<?= esc(url_to('order-link-request', $publicId), 'attr'); ?>" class="mt-8 space-y-4" data-order-link-request>
            <?= csrf_field(); ?>
            <h2 class="text-2xl"><?= esc(lang('Orders.link.formTitle')); ?></h2>
            <div>
                <label for="order-link-email" class="field-label"><?= esc(lang('Orders.link.email')); ?></label>
                <input type="email" id="order-link-email" name="email" maxlength="255" required autocomplete="email" class="field-input"
                    value="<?= esc($email, 'attr'); ?>" aria-describedby="order-link-email-hint<?= $error === null ? '' : ' order-link-email-error'; ?>"<?= $error === null ? '' : ' aria-invalid="true"'; ?>>
                <p id="order-link-email-hint" class="field-hint"><?= esc(lang('Orders.link.emailHint')); ?></p>
                <?php if ($error !== null): ?>
                    <p id="order-link-email-error" class="field-error"><?= esc($error); ?></p>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary"><?= esc(lang('Orders.link.submit')); ?></button>
        </form>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
