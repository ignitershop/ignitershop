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
 *
 * The colours, the fonts and the logo come from Config\Mail (emailTheme()).
 * The logo replaces the header only when it is the shop's name (no own brand).
 */
$locale ??= service('request')->getLocale();
$ownBrand = $brand !== null && $brand !== (string) setting('Shop.name');
$brand ??= (string) setting('Shop.name');
$action ??= null;
$footer ??= '';
$footerHtml ??= '';
$width ??= 600;
$theme    = config('Mail')->emailTheme();
$accent   = $theme['button'];
$font     = 'font-family: ' . $theme['font'] . ';';        // checked by emailTheme(): letters, digits, space, comma, quote, hyphen
$headFont = 'font-family: ' . $theme['headingFont'] . ';';

$brandCell = $theme['logo'] !== '' && ! $ownBrand
    ? '<td align="center" style="padding-bottom: 24px;" data-mail-brand><img src="' . esc($theme['logo'], 'attr') . '" alt="' . esc($brand, 'attr') . '" width="' . $theme['logoWidth'] . '" style="display: block; margin: 0 auto; border: 0; height: auto; max-width: 100%; width: ' . $theme['logoWidth'] . 'px;"></td>' . "\n"
    : '<td align="center" style="padding-bottom: 24px; ' . ($ownBrand ? $font : $headFont) . ' font-size: 18px; font-weight: bold; color: ' . $theme['text'] . ';" data-mail-brand>' . esc($brand) . '</td>' . "\n";

if ($theme['headingFont'] !== $theme['font']) {
    $content = str_replace(['<h1 style="', '<h2 style="'], ['<h1 style="' . $headFont . ' ', '<h2 style="' . $headFont . ' '], $content);
}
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
<body style="margin: 0; padding: 0; background-color: <?= $theme['background']; ?>;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; background-color: <?= $theme['background']; ?>;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="width: 100%; max-width: <?= (int) $width; ?>px;">
                    <?php if ($brand !== '') : ?>
                        <tr>
                            <?= $brandCell; ?>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="padding: 32px 24px; background-color: <?= $theme['card']; ?>; border: 1px solid <?= $theme['border']; ?>; <?= $theme['bar'] !== '' ? 'border-top: 4px solid ' . $theme['bar'] . '; ' : ''; ?>border-radius: 12px; <?= $font; ?> font-size: 15px; line-height: 24px; color: <?= $theme['text']; ?>;">
                            <?= $content; ?>
                            <?php if ($action !== null && ($action['style'] ?? 'button') === 'button') : ?>
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 24px auto 0;">
                                    <tr>
                                        <td align="center" bgcolor="<?= $accent; ?>" style="border-radius: 6px;">
                                            <a href="<?= esc($action['url'], 'attr'); ?>" style="display: inline-block; padding: 12px 24px; <?= $font; ?> font-size: 15px; font-weight: bold; color: <?= $theme['buttonText']; ?>; text-decoration: none; border-radius: 6px;"><?= esc($action['label']); ?></a>
                                        </td>
                                    </tr>
                                </table>
                            <?php elseif ($action !== null) : ?>
                                <p style="margin: 24px 0 0;"><a href="<?= esc($action['url'], 'attr'); ?>" style="color: <?= $theme['text']; ?>; font-weight: bold;"><?= esc($action['label']); ?></a></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($footer !== '' || $footerHtml !== '') : ?>
                        <tr>
                            <td align="center" style="padding-top: 16px; <?= $font; ?> font-size: 12px; line-height: 18px; color: <?= $theme['muted']; ?>;" data-mail-footer>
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
