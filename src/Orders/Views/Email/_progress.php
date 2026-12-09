<?php

/**
 * The steps of the order (received, paid, being prepared, shipped) in a
 * customer e-mail, the current one highlighted. Nothing unless
 * Orders::$mailProgress is on.
 *
 * @var \IgniterShop\Orders\Entities\Order $order
 * @var string                             $locale
 */
$steps  = (new IgniterShop\Orders\Libraries\OrderProgress())->steps($order, $locale);
$accent = config('Mail')->accentColor();
?>
<?php if ($steps !== []) : ?>
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 24px;" data-order-progress>
        <tr>
            <?php foreach ($steps as $step) : ?>
                <td width="25%" align="center" valign="top" style="padding: 0 2px; font-family: Helvetica, Arial, sans-serif; font-size: 12px; line-height: 16px; <?= $step['state'] === 'current' ? 'font-weight: bold; color: #1c1917;' : ($step['state'] === 'done' ? 'color: #1c1917;' : 'color: #a8a29e;'); ?>" data-step="<?= esc($step['key'], 'attr'); ?>" data-state="<?= esc($step['state'], 'attr'); ?>">
                    <div style="height: 4px; line-height: 4px; font-size: 0; border-radius: 2px; margin-bottom: 6px; background-color: <?= $step['state'] === 'todo' ? '#e7e5e4' : $accent; ?>;">&nbsp;</div>
                    <?= esc($step['label']); ?>
                </td>
            <?php endforeach; ?>
        </tr>
    </table>
<?php endif; ?>
