<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Jobs\SellerMailJob;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use InvalidArgumentException;
use RuntimeException;

/**
 * E-mails to the seller (setting('Seller.email')): a new order, and the
 * low-stock alert. Nothing is queued or sent while the address is empty.
 * They are written in the shop's default language.
 *
 * queue() pushes a job (SellerMailJob, registered as `seller-mail`); the
 * queue worker calls send().
 *
 * @internal
 */
final class SellerMailer
{
    public const string JOB       = 'seller-mail';
    public const string NEW_ORDER = 'new-order';
    public const string LOW_STOCK = 'low-stock';
    public const array MAILS      = [self::NEW_ORDER, self::LOW_STOCK];

    /**
     * The seller's address, or null when none is set.
     */
    public static function recipient(): ?string
    {
        helper('setting');
        $email = setting('Seller.email');

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    /**
     * @param list<array{sku: string, name: string, stock: int}> $variants the low variants (low-stock mail only)
     *
     * @see SellerMailJob
     */
    public function queue(Order $order, string $mail, array $variants = []): bool
    {
        self::assertMail($mail);

        if (self::recipient() === null) {
            return false;
        }

        $result = service('queue')->push(config(OrdersConfig::class)->mailQueue, self::JOB, [
            'order_id' => $order->id,
            'mail'     => $mail,
            'variants' => $variants,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Order {number}: could not queue the seller {mail} e-mail: {error}', [
                'number' => $order->number,
                'mail'   => $mail,
                'error'  => (string) $result->getError(),
            ]);
        }

        return $result->getStatus();
    }

    /**
     * Sends the mail now.
     *
     * @param list<array{sku: string, name: string, stock: int}> $variants
     *
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(int $orderId, string $mail, array $variants = []): void
    {
        self::assertMail($mail);

        $recipient = self::recipient();
        $order     = model(OrderModel::class, false)->find($orderId);

        if ($recipient === null || ! $order instanceof Order) {
            return;
        }

        $locale   = config('App')->defaultLocale;
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($recipient)
                ->setSubject($this->subject($order, $mail))
                ->setMessage($this->render($order, $mail, $variants, $locale));

            if (! $email->send(false)) {
                throw new RuntimeException('Order ' . $order->number . ': the seller ' . $mail . ' e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(Order $order, string $mail): string
    {
        return lang('Orders.sellerMail.' . $mail . '.subject', [$order->number]);
    }

    /**
     * @param list<array{sku: string, name: string, stock: int}> $variants
     */
    public function render(Order $order, string $mail, array $variants, string $locale): string
    {
        helper('money');

        return view('IgniterShop\Orders\Views\Email\seller_' . str_replace('-', '_', $mail), [
            'order'    => $order,
            'items'    => model(OrderItemModel::class, false)->forOrder($order->id),
            'variants' => $variants,
            'subject'  => $this->subject($order, $mail),
            'locale'   => $locale,
            'link'     => url_to('admin-order-show', $order->id),
        ], ['saveData' => false]);
    }

    private static function assertMail(string $mail): void
    {
        if (! in_array($mail, self::MAILS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown seller mail "%s".', $mail));
        }
    }
}
