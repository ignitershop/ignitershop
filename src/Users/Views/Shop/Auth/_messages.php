<?php if (session('error') !== null) : ?>
    <div class="alert alert-danger mb-6" role="alert">
        <?= esc(session('error')); ?>
    </div>
<?php elseif (session('errors') !== null) : ?>
    <div class="alert alert-danger mb-6" role="alert">
        <?php if (is_array(session('errors'))) : ?>
            <ul class="list-inside list-disc space-y-1">
                <?php foreach (session('errors') as $error) : ?>
                    <li><?= esc($error); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <?= esc(session('errors')); ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (session('message') !== null) : ?>
    <div class="alert alert-success mb-6" role="status">
        <?= esc(session('message')); ?>
    </div>
<?php endif; ?>
