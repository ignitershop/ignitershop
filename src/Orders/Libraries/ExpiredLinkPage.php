<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Orders\Entities\Order;

/**
 * The page a genuine but expired order link opens (order page, invoice,
 * pay button, withdrawal and complaint entry): 410, nothing about the
 * order, a sign-in button when the order belongs to an account, and the
 * "send me a new link" form (OrderController::requestLink).
 *
 * @internal
 */
final class ExpiredLinkPage
{
    public static function respond(Order $order, ResponseInterface $response): ResponseInterface
    {
        $signIn = $order->user_id !== null && auth()->id() === null;

        if ($signIn) {
            // Signed in, the owner lands on the order page.
            session()->setTempdata('beforeLoginUrl', url_to('order-show', $order->public_id), 300);
        }

        return self::noIndex($response)
            ->setStatusCode(410)
            ->setBody(self::render($order->public_id, ['signIn' => $signIn]));
    }

    /**
     * @param array{signIn?: bool, sent?: bool, error?: string|null, notice?: string|null, email?: string} $data
     */
    public static function render(string $publicId, array $data = []): string
    {
        return view('IgniterShop\Orders\Views\Shop\link_expired', $data + [
            'publicId' => $publicId,
            'signIn'   => false,
            'sent'     => false,
            'error'    => null,
            'notice'   => null,
            'email'    => '',
        ]);
    }

    public static function noIndex(ResponseInterface $response): ResponseInterface
    {
        return $response->setHeader('X-Robots-Tag', 'noindex, nofollow')->setHeader('Referrer-Policy', 'no-referrer');
    }
}
