<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use Closure;
use CodeIgniter\Email\Email;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Jobs\OrderMailJob;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Payments\Libraries\QrImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * E-mails to the customer about their order. queue() pushes a job
 * (OrderMailJob, registered as `order-mail`); the queue worker calls
 * send(), which renders the mail in the order's language.
 *
 * @internal
 */
final class OrderMailer
{
    public const string JOB          = 'order-mail';
    public const string CONFIRMATION = 'confirmation';
    public const string PROCESSING   = 'processing';
    public const string SHIPPED      = 'shipped';
    public const string CANCELLED    = 'cancelled';
    public const string LINK         = 'link';
    public const array MAILS         = [self::CONFIRMATION, self::PROCESSING, self::SHIPPED, self::CANCELLED, self::LINK];

    /**
     * @see OrderMailJob
     */
    public function queue(Order $order, string $mail): bool
    {
        self::assertMail($mail);

        $result = service('queue')->push(config(OrdersConfig::class)->mailQueue, self::JOB, [
            'order_id' => $order->id,
            'mail'     => $mail,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Order {number}: could not queue the {mail} e-mail: {error}', [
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
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(int $orderId, string $mail): void
    {
        self::assertMail($mail);

        $order = model(OrderModel::class, false)->find($orderId);

        if (! $order instanceof Order) {
            log_message('warning', 'Order mail {mail}: order {id} does not exist.', ['mail' => $mail, 'id' => $orderId]);

            return;
        }

        if (! self::stillApplies($order, $mail)) {
            log_message('info', 'Order mail {mail}: order {number} is {status} now, skipped.', ['mail' => $mail, 'number' => $order->number, 'status' => $order->status]);

            return;
        }

        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($order->locale);

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($order->email)
                ->setSubject($this->subject($order, $mail))
                ->setMessage($this->render($order, $mail, self::inlineQr($email)));

            if (! $email->send(false)) {
                throw new RuntimeException('Order ' . $order->number . ': the ' . $mail . ' e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(Order $order, string $mail): string
    {
        return lang('Orders.mail.' . $mail . '.subject', [$order->number], $order->locale);
    }

    /**
     * The HTML body, in the current language.
     *
     * @param (Closure(PaymentQr): (string|null))|null $qrImage turns the payment QR code into an image URL; without it the e-mail has no QR
     */
    public function render(Order $order, string $mail, ?Closure $qrImage = null): string
    {
        self::assertMail($mail);
        helper('money');

        $payment      = model(PaymentModel::class, false)->firstPayment($order->id);
        $instructions = $mail === self::CONFIRMATION && $order->awaitsPayment() ? PaymentInstructions::present($payment, $order->locale, $order->currency) : null;
        $qr           = $instructions['qr'] ?? null;

        $items = model(OrderItemModel::class, false)->forOrder($order->id);

        return view('IgniterShop\Orders\Views\Email\\' . $mail, [
            'order'        => $order,
            'items'        => $items,
            'itemImages'   => $mail === self::CONFIRMATION ? (new OrderItemImages())->forItems($items) : [],
            'instructions' => $instructions,
            'qrImageSrc'   => $qr !== null && $qrImage !== null ? $qrImage($qr) : null,
            'link'         => (new OrderLinks())->signedUrl($order),
            'subject'      => $this->subject($order, $mail),
            'lifetimeDays' => OrdersConfig::current()->linkLifetimeDays,
            'locale'       => $order->locale,
            'seller'       => self::seller(),
        ], ['saveData' => false]);
    }

    /**
     * The seller's details from the shop settings (Seller), for the e-mail
     * footer. Empty values are left out.
     *
     * @return array<string, string>
     */
    private static function seller(): array
    {
        helper('setting');

        $seller = [];

        foreach (['companyName', 'street', 'zip', 'city', 'countryCode', 'companyId', 'taxId', 'vatId', 'email', 'phone'] as $key) {
            $value = setting('Seller.' . $key);

            if (is_scalar($value) && trim((string) $value) !== '') {
                $seller[$key] = trim((string) $value);
            }
        }

        return $seller;
    }

    /**
     * Attaches the payment QR code as an inline PNG and returns its cid:
     * URL. Many mail clients block SVG and data: images.
     *
     * @return Closure(PaymentQr): (string|null)
     */
    private static function inlineQr(Email $email): Closure
    {
        return static function (PaymentQr $qr) use ($email): ?string {
            if (! QrImage::canRenderPng()) {
                return null;
            }

            $name = 'payment-qr.png';
            $email->attach($qr->png(), 'inline', $name, 'image/png');
            $cid = $email->setAttachmentCID($name);

            return is_string($cid) ? 'cid:' . $cid : null;
        };
    }

    /**
     * Whether a status mail still tells the truth when it is sent: the
     * queue may run it late or retry it, and a carrier sync steps an order
     * through several statuses at once, so a "processing" mail for an order
     * that has shipped or been cancelled in the meantime is dropped.
     */
    private static function stillApplies(Order $order, string $mail): bool
    {
        return match ($mail) {
            self::PROCESSING => $order->status() === Status::Processing,
            self::SHIPPED    => $order->status() === Status::Shipped || $order->status() === Status::Completed,
            self::CANCELLED  => $order->isCancelled(),
            default          => true,
        };
    }

    private static function assertMail(string $mail): void
    {
        if (! in_array($mail, self::MAILS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown order mail "%s".', $mail));
        }
    }
}
