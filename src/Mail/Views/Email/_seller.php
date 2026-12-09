<?php

/**
 * The seller's details in the footer of the customer e-mails (orders,
 * cart reminders): who the customer deals with, as consumer law asks.
 *
 * @var array<string, string> $seller
 */
?>
<p style="margin: 12px 0 0;" data-seller>
    <?= esc($seller['companyName'] ?? ''); ?>
    <?php if (isset($seller['street'])) : ?>, <?= esc($seller['street']); ?>, <?= esc(trim(($seller['zip'] ?? '') . ' ' . ($seller['city'] ?? ''))); ?><?php endif; ?>
    <?php foreach (['companyId', 'taxId', 'vatId'] as $key) : ?>
        <?php if (isset($seller[$key])) : ?><br><?= esc(lang('Mail.seller.' . $key)); ?>: <?= esc($seller[$key]); ?><?php endif; ?>
    <?php endforeach; ?>
    <?php if (isset($seller['email']) || isset($seller['phone'])) : ?>
        <br><?= esc(lang('Mail.seller.contact')); ?>:
        <?php if (isset($seller['email'])) : ?><a href="mailto:<?= esc($seller['email'], 'attr'); ?>" style="color: #78716c;"><?= esc($seller['email']); ?></a><?php endif; ?>
        <?= esc($seller['phone'] ?? ''); ?>
    <?php endif; ?>
</p>
