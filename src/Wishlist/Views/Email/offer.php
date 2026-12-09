<?php

/**
 * The discount offer for a product on the customer's wishlist, in the
 * shared e-mail frame (IgniterShop\Mail).
 *
 * @var IgniterShop\Discounts\Entities\Discount $discount
 * @var array{name: string, url: string}    $product
 * @var string                              $locale
 * @var string                              $subject
 * @var string                              $unsubscribeUrl signed
 * @var array<string, string>               $seller
 */
$validity = '';

if ($discount->ends_at !== null) {
    $validity = $discount->starts_at !== null && $discount->starts_at->isAfter('now')
        ? lang('Wishlist.mail.validFromTo', [$discount->starts_at->toLocalizedString(lang('App.formats.dateTime')), $discount->ends_at->toLocalizedString(lang('App.formats.dateTime'))])
        : lang('Wishlist.mail.validUntil', [$discount->ends_at->toLocalizedString(lang('App.formats.dateTime'))]);
}

$content = '<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;">' . esc(lang('Wishlist.mail.heading')) . '</h1>'
    . '<p style="margin: 0 0 16px;">' . esc(lang('Wishlist.mail.body', [$product['name'], $discount->valueLabel()])) . '</p>'
    . '<p style="margin: 0 0 8px;">' . esc(lang('Wishlist.mail.codeLabel')) . '</p>'
    . '<p style="margin: 0 0 16px; font-size: 22px; font-weight: bold; letter-spacing: 2px;" data-offer-code>' . esc((string) $discount->code) . '</p>'
    . ($validity === '' ? '' : '<p style="margin: 0;">' . esc($validity) . '</p>');
$footerHtml = '<br><a href="' . esc($unsubscribeUrl, 'attr') . '" style="color: #78716c;" data-wishlist-unsubscribe>' . esc(lang('Wishlist.mail.unsubscribe')) . '</a>'
    . ($seller === [] ? '' : view('IgniterShop\Mail\Views\Email\_seller', ['seller' => $seller], ['saveData' => false]));
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject'    => $subject,
    'locale'     => $locale,
    'brand'      => null,
    'content'    => $content,
    'action'     => ['url' => $product['url'], 'label' => lang('Wishlist.mail.button')],
    'footer'     => lang('Wishlist.mail.why'),
    'footerHtml' => $footerHtml,
    'width'      => null,
    'customer'   => true,
], ['saveData' => false]); ?>
