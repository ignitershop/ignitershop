<?php

/**
 * The quote to the customer, with the signed link to the quote page.
 *
 * @var \IgniterShop\Inquiries\Entities\Inquiry $inquiry
 * @var string|null                         $link
 */
$until = $inquiry->validUntilTime();
$date  = $until !== null ? $until->toLocalizedString(lang('App.formats.date')) : '';
?>
<?= $this->extend('IgniterShop\Inquiries\Views\Email\layout'); ?>

<?= $this->section('content'); ?>
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;"><?= esc($inquiry->text('mail.quote.heading', [$inquiry->number])); ?></h1>
<p style="margin: 0 0 16px;"><?= esc($inquiry->text('mail.quote.intro')); ?></p>
<?= $this->include('IgniterShop\Inquiries\Views\Email\_details'); ?>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; margin: 0 0 16px; font-size: 14px; line-height: 22px;">
    <tr>
        <td style="padding: 4px 12px 4px 0; color: #57534e;"><?= esc(lang('Inquiries.quote.unitPrice')); ?></td>
        <td style="padding: 4px 0;"><?= esc(format_money((int) $inquiry->price_gross)); ?></td>
    </tr>
    <tr>
        <td style="padding: 4px 12px 4px 0; color: #57534e;"><?= esc(lang('Inquiries.quote.total')); ?></td>
        <td style="padding: 4px 0; font-weight: bold;" data-quote-total><?= esc(format_money($inquiry->totalGross())); ?></td>
    </tr>
    <tr>
        <td style="padding: 4px 12px 4px 0; color: #57534e;"><?= esc(lang('Inquiries.quote.productionTime')); ?></td>
        <td style="padding: 4px 0;"><?= esc(lang('Inquiries.quote.productionDays', [(int) $inquiry->production_days])); ?></td>
    </tr>
    <tr>
        <td style="padding: 4px 12px 4px 0; color: #57534e;"><?= esc(lang('Inquiries.quote.validUntil')); ?></td>
        <td style="padding: 4px 0;"><?= esc($date); ?></td>
    </tr>
</table>
<?php if ($inquiry->quote_message !== null) : ?>
    <p style="margin: 0 0 16px; white-space: pre-line;"><?= esc($inquiry->quote_message); ?></p>
<?php endif; ?>
<p style="margin: 0 0 16px; padding: 8px 12px; background-color: #fffbeb; border: 1px solid #fcd34d; border-radius: 6px; font-size: 13px; line-height: 20px;"><?= esc($inquiry->text('quote.noWithdrawal')); ?></p>
<?php if ($link !== null) : ?>
    <?php $theme = config('Mail')->emailTheme(); ?>
    <p style="margin: 24px 0 8px;"><a href="<?= esc($link, 'attr'); ?>" style="display: inline-block; padding: 12px 20px; background-color: <?= $theme['button']; ?>; color: <?= $theme['buttonText']; ?>; font-family: <?= $theme['font']; ?>; font-weight: bold; text-decoration: none; border-radius: 6px;" data-quote-link><?= esc($inquiry->text('mail.quote.button')); ?></a></p>
    <p style="margin: 0; font-size: 13px; color: #57534e;"><?= esc($inquiry->text('mail.quote.link', [$date])); ?></p>
<?php endif; ?>
<?= $this->endSection(); ?>
