<?php

/**
 * @var list<array{label: string, url: string}> $documents
 */
?>
<section class="mt-8 panel px-5 py-4 text-sm" data-invoices>
    <h2 class="font-semibold"><?= esc(lang('Invoices.shop.title')); ?></h2>
    <ul class="mt-2 space-y-1">
        <?php foreach ($documents as $document) : ?>
            <li><a href="<?= esc($document['url'], 'attr'); ?>" class="underline" rel="nofollow"><?= esc(lang('Invoices.shop.download', [$document['label']])); ?></a></li>
        <?php endforeach; ?>
    </ul>
</section>
