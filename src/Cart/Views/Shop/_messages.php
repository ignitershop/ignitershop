<?php
/**
 * @var string|null           $message
 * @var array<string, string> $errors
 */
?>
<?php if (($message ?? null) !== null) : ?>
    <p role="status" class="alert alert-success mt-6"><?= esc($message); ?></p>
<?php endif; ?>

<?php if (($errors ?? []) !== []) : ?>
    <ul role="alert" class="alert alert-danger mt-6 space-y-1">
        <?php foreach ($errors as $error) : ?>
            <li><?= esc($error); ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
