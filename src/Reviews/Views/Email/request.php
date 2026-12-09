<?php

/**
 * The review request, in the shared e-mail frame (IgniterShop\Mail).
 *
 * @var IgniterShop\Orders\Entities\Order $order
 * @var string                        $reviewUrl      signed, expiring
 * @var string                        $unsubscribeUrl signed
 * @var array<string, string>         $seller
 */
$content = '<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 28px;">' . esc(lang('Reviews.request.heading')) . '</h1>'
    . '<p style="margin: 0;">' . esc(lang('Reviews.request.body', [$order->number])) . '</p>';
$footerHtml = '<br><a href="' . esc($unsubscribeUrl, 'attr') . '" style="color: #78716c;" data-review-unsubscribe>' . esc(lang('Reviews.request.unsubscribe')) . '</a>'
    . ($seller === [] ? '' : view('IgniterShop\Mail\Views\Email\_seller', ['seller' => $seller], ['saveData' => false]));
?>
<?= view('IgniterShop\Mail\Views\Email\frame', [
    'subject'    => lang('Reviews.request.subject', [$order->number]),
    'locale'     => $order->locale,
    'brand'      => null,
    'content'    => $content,
    'action'     => ['url' => $reviewUrl, 'label' => lang('Reviews.request.button')],
    'footer'     => lang('Reviews.request.why'),
    'footerHtml' => $footerHtml,
    'width'      => null,
    'customer'   => true,
], ['saveData' => false]); ?>
