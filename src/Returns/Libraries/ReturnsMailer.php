<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\SellerMailer;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Jobs\ReturnsMailJob;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Models\WithdrawalModel;
use InvalidArgumentException;
use RuntimeException;

/**
 * E-mails about withdrawals and complaints:
 *
 * - `received`: the confirmation to the customer, at once after
 *   submitting; it repeats what was submitted and when (the confirmation
 *   on a durable medium the law asks for);
 * - `status`: the customer, after the staff change the status;
 * - `seller`: the notification to the seller (Seller.email; skipped while
 *   it is empty), in the shop's default language;
 * - `access`: the signed link to the form, sent to the order's e-mail when
 *   someone looks the order up by its number and e-mail. Its id is the
 *   order's, not a record's.
 *
 * queue() pushes a job (ReturnsMailJob, `returns-mail`); the worker calls
 * send(), which renders the mail in the record's (for `access`, the
 * order's) language.
 *
 * @internal
 */
final class ReturnsMailer
{
    public const string JOB        = 'returns-mail';
    public const string WITHDRAWAL = 'withdrawal';
    public const string COMPLAINT  = 'complaint';
    public const string RECEIVED   = 'received';
    public const string STATUS     = 'status';
    public const string SELLER     = 'seller';
    public const string ACCESS     = 'access';
    public const array KINDS       = [self::WITHDRAWAL, self::COMPLAINT];
    public const array MAILS       = [self::RECEIVED, self::STATUS, self::SELLER, self::ACCESS];

    /**
     * @see ReturnsMailJob
     */
    public function queue(string $kind, int $id, string $mail): bool
    {
        self::assert($kind, $mail);

        if ($mail === self::SELLER && SellerMailer::recipient() === null) {
            return false;
        }

        $result = service('queue')->push(config(ReturnsConfig::class)->mailQueue, self::JOB, [
            'kind' => $kind,
            'id'   => $id,
            'mail' => $mail,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Returns: could not queue the {kind} {mail} e-mail for {id}: {error}', [
                'kind'  => $kind,
                'mail'  => $mail,
                'id'    => $id,
                'error' => (string) $result->getError(),
            ]);
        }

        return $result->getStatus();
    }

    /**
     * Sends the mail now.
     *
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(string $kind, int $id, string $mail): void
    {
        self::assert($kind, $mail);

        if ($mail === self::ACCESS) {
            $this->sendAccess($kind, $id);

            return;
        }

        $record = $kind === self::WITHDRAWAL
            ? model(WithdrawalModel::class, false)->find($id)
            : model(ComplaintModel::class, false)->find($id);

        if (! $record instanceof Withdrawal && ! $record instanceof Complaint) {
            log_message('warning', 'Returns mail: {kind} {id} does not exist.', ['kind' => $kind, 'id' => $id]);

            return;
        }

        $order = model(OrderModel::class, false)->find($record->order_id);

        if (! $order instanceof Order) {
            return;
        }

        $recipient = $mail === self::SELLER ? SellerMailer::recipient() : $record->email;

        if ($recipient === null) {
            return;
        }

        $locale   = $mail === self::SELLER ? config('App')->defaultLocale : $record->locale;
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($recipient)
                ->setSubject($this->subject($kind, $mail, $record, $order))
                ->setMessage($this->render($kind, $mail, $record, $order, $locale));

            if (! $email->send(false)) {
                throw new RuntimeException('Returns: the ' . $kind . ' ' . $mail . ' e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(string $kind, string $mail, Complaint|Withdrawal $record, Order $order): string
    {
        $reference = $record instanceof Complaint ? $record->number : $order->number;

        return lang('Returns.mail.' . $kind . '.' . $mail . '.subject', [$reference]);
    }

    /**
     * The HTML body, in the current language.
     */
    public function render(string $kind, string $mail, Complaint|Withdrawal $record, Order $order, string $locale): string
    {
        helper('money');

        $iban   = null;
        $refund = null;

        if ($record instanceof Withdrawal) {
            $plain  = (new IbanCipher())->decrypt($record->iban_encrypted);
            $iban   = $plain === null ? null : IbanCipher::mask($plain);
            $refund = (new WithdrawalRefund())->amounts($record, $order);
        }

        $config = config(ReturnsConfig::class);

        return view('IgniterShop\Returns\Views\Email\\' . $kind . '_' . $mail, [
            'record'  => $record,
            'order'   => $order,
            'iban'    => $iban,
            'refund'  => $refund,
            'locale'  => $locale,
            'subject' => $this->subject($kind, $mail, $record, $order),
            'link'    => $mail === self::SELLER
                ? url_to($kind === self::WITHDRAWAL ? 'admin-withdrawal-show' : 'admin-complaint-show', $record->id)
                : (new OrderLinks())->signedUrl($order),
            'actionLabel'     => null,
            'seller'          => $mail === self::SELLER,
            'brand'           => $mail === self::SELLER ? self::brand() : null,
            'goodsReturnDays' => $config->goodsReturnDays,
            'refundDays'      => $config->refundDays,
            'complaintDays'   => $config->complaintDays,
        ], ['saveData' => false]);
    }

    /**
     * The HTML body of the `access` mail, in the current language: the
     * signed link to the order's withdrawal or complaint form.
     */
    public function renderAccess(string $kind, Order $order): string
    {
        self::assert($kind, self::ACCESS);

        $route   = 'order-' . $kind;
        $subject = lang('Returns.mail.access.' . $kind . '.subject', [$order->number]);

        if (in_array($order->locale, ShopLocales::prefixed(), true)) {
            $route = ShopLocales::routeName($order->locale, $route);
        }

        return view('IgniterShop\Returns\Views\Email\access', [
            'kind'        => $kind,
            'order'       => $order,
            'link'        => OrderAccess::signedUrl($route, $order),
            'actionLabel' => lang('Returns.mail.access.' . $kind . '.action'),
            'locale'      => $order->locale,
            'subject'     => $subject,
            'seller'      => false,
            'brand'       => null,
        ], ['saveData' => false]);
    }

    /**
     * The seller's company name for the header of the e-mails to the seller;
     * the customer's e-mails show the shop's name (the frame's default).
     */
    private static function brand(): string
    {
        helper('setting');
        $name = setting('Seller.companyName');

        return is_string($name) && trim($name) !== '' ? trim($name) : (string) setting('Shop.name');
    }

    /**
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    private function sendAccess(string $kind, int $orderId): void
    {
        $order = model(OrderModel::class, false)->find($orderId);

        if (! $order instanceof Order) {
            log_message('warning', 'Returns mail: order {id} does not exist.', ['id' => $orderId]);

            return;
        }

        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($order->locale);

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($order->email)
                ->setSubject(lang('Returns.mail.access.' . $kind . '.subject', [$order->number]))
                ->setMessage($this->renderAccess($kind, $order));

            if (! $email->send(false)) {
                throw new RuntimeException('Returns: the ' . $kind . ' access e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    private static function assert(string $kind, string $mail): void
    {
        if (! in_array($kind, self::KINDS, true) || ! in_array($mail, self::MAILS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown returns mail "%s/%s".', $kind, $mail));
        }
    }
}
