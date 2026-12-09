<?php

/**
 * The frame of every e-mail the shop sends: header with the shop name, the
 * white card with the content, an optional button or link, and a footer.
 * Inline styles only, as mail clients ignore stylesheets. Domain layouts
 * render it with their section, e.g. IgniterShop\Orders\Views\Email\layout:
 *
 *     <?= view('IgniterShop\Mail\Views\Email\frame', [
 *         'subject' => $subject,
 *         'content' => $this->renderSection('content'),
 *         'action'  => ['url' => $link, 'label' => lang('Orders.mail.viewOrder')],
 *         'footer'  => lang('Orders.mail.footer', [setting('Shop.name')]),
 *         'customer' => true, // an e-mail to a customer: the optional signature, help line and links
 *     ]); ?>
 *
 * Pass every variable below, null where there is none: the renderer keeps
 * the data of earlier views of the same request (a queue worker sends many
 * e-mails), and a missing one would show the previous e-mail's value.
 *
 * @var string                                                         $subject
 * @var string                                                         $content    HTML of the domain's view, already escaped
 * @var string|null                                                    $locale     default: the request's
 * @var string|null                                                    $brand      header; default: the shop name
 * @var array{url: string, label: string, style?: 'button'|'link'}|null $action
 * @var string|null                                                    $footer     plain text
 * @var string|null                                                    $footerHtml HTML under the footer text, already escaped (seller details, who signed in)
 * @var int|null                                                       $width      of the card in pixels, default 600
 * @var bool|null                                                      $customer   whether the e-mail goes to a customer: it gets the optional signature, help line, social link and footer links (EmailExtras)
 */
$locale ??= service('request')->getLocale();
$brand ??= (string) setting('Shop.name');
$action ??= null;
$footer ??= '';
$footerHtml ??= '';
$width ??= 600;
$accent = config('Mail')->accentColor();
$font   = 'font-family: Helvetica, Arial, sans-serif;';
?>
<?php
$customer = ($customer ?? false) === true;
$extras     = $customer ? new IgniterShop\Mail\Libraries\EmailExtras() : null;
$signature  = $extras?->signature($locale) ?? '';
$help       = $extras?->help($locale) ?? '';
$footerHtml = ($extras?->footerLinks($locale) ?? '') . $footerHtml;
?>
<!DOCTYPE html>
<html lang="<?= esc($locale, 'attr'); ?>">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <title><?= esc($subject); ?></title>
</head>
<body style="margin: 0; padding: 0; background-color: #f5f5f4;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; background-color: #f5f5f4;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; max-width: <?= (int) $width; ?>px;">
                    <?php if ($brand !== '') : ?>
                        <tr>
                            <td align="center" style="padding-bottom: 24px; <?= $font; ?> font-size: 18px; font-weight: bold; color: #1c1917;" data-mail-brand><?= esc($brand); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="padding: 32px 24px; background-color: #ffffff; border: 1px solid #e7e5e4; border-radius: 12px; <?= $font; ?> font-size: 15px; line-height: 24px; color: #1c1917;">
                            <?= $content; ?>
                            <?php if ($action !== null && ($action['style'] ?? 'button') === 'button') : ?>
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 24px auto 0;">
                                    <tr>
                                        <td align="center" bgcolor="<?= $accent; ?>" style="border-radius: 6px;">
                                            <a href="<?= esc($action['url'], 'attr'); ?>" style="display: inline-block; padding: 12px 24px; <?= $font; ?> font-size: 15px; font-weight: bold; color: #ffffff; text-decoration: none; border-radius: 6px;"><?= esc($action['label']); ?></a>
                                        </td>
                                    </tr>
                                </table>
                            <?php elseif ($action !== null) : ?>
                                <p style="margin: 24px 0 0;"><a href="<?= esc($action['url'], 'attr'); ?>" style="color: #1c1917; font-weight: bold;"><?= esc($action['label']); ?></a></p>
                            <?php endif; ?>
                            <?= $signature; ?>
                        </td>
                    </tr>
                    <?php if ($help !== '') : ?>
                        <tr>
                            <td align="center" style="<?= $font; ?> color: #78716c;"><?= $help; ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($footer !== '' || $footerHtml !== '') : ?>
                        <tr>
                            <td align="center" style="padding-top: 16px; <?= $font; ?> font-size: 12px; line-height: 18px; color: #78716c;" data-mail-footer>
                                <?= esc($footer); ?>
                                <?= $footerHtml; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
