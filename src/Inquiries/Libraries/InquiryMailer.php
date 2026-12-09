<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Jobs\InquiryMailJob;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Orders\Libraries\SellerMailer;
use InvalidArgumentException;
use RuntimeException;

/**
 * E-mails about requests of every type (the texts that differ
 * by type come from Inquiry::text()):
 *
 * - `received`: confirmation to the customer, with what they asked for;
 * - `seller`: a new request, to the seller (Seller.email; skipped while
 *   it is empty), in the shop's default language;
 * - `quote`: the quote to the customer, with the signed link to accept it;
 * - `accepted`: the customer accepted the quote, to the seller;
 * - `declined`: the seller will not make it, to the customer.
 *
 * queue() pushes a job (InquiryMailJob, `inquiry-mail`); the worker calls
 * send(), which renders the mail in the request's language. The quote link
 * is signed when the mail is rendered.
 *
 * @internal
 */
final class InquiryMailer
{
    public const string JOB      = 'inquiry-mail';
    public const string RECEIVED = 'received';
    public const string SELLER   = 'seller';
    public const string QUOTE    = 'quote';
    public const string ACCEPTED = 'accepted';
    public const string DECLINED = 'declined';
    public const array MAILS     = [self::RECEIVED, self::SELLER, self::QUOTE, self::ACCEPTED, self::DECLINED];
    public const array TO_SELLER = [self::SELLER, self::ACCEPTED];

    /**
     * @see InquiryMailJob
     */
    public function queue(int $id, string $mail): bool
    {
        self::assert($mail);

        if (self::isForSeller($mail) && SellerMailer::recipient() === null) {
            return false;
        }

        $result = service('queue')->push(config(InquiriesConfig::class)->mailQueue, self::JOB, [
            'id'   => $id,
            'mail' => $mail,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Inquiries: could not queue the {mail} e-mail for {id}: {error}', [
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
    public function send(int $id, string $mail): void
    {
        self::assert($mail);

        $inquiry = model(InquiryModel::class, false)->find($id);

        if (! $inquiry instanceof Inquiry) {
            log_message('warning', 'Inquiry mail: inquiry {id} does not exist.', ['id' => $id]);

            return;
        }

        $recipient = self::isForSeller($mail) ? SellerMailer::recipient() : $inquiry->email;

        if ($recipient === null) {
            return;
        }

        $locale   = self::isForSeller($mail) ? config('App')->defaultLocale : $inquiry->locale;
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($recipient)
                ->setSubject($this->subject($mail, $inquiry))
                ->setMessage($this->render($mail, $inquiry, $locale));

            if (! self::isForSeller($mail)) {
                $replyTo = SellerMailer::recipient();

                if ($replyTo !== null) {
                    $email->setReplyTo($replyTo);
                }
            }

            if (! $email->send(false)) {
                throw new RuntimeException('Inquiries: the ' . $mail . ' e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(string $mail, Inquiry $inquiry): string
    {
        return $inquiry->text('mail.' . $mail . '.subject', [$inquiry->number]);
    }

    /**
     * The HTML body, in the current language.
     */
    public function render(string $mail, Inquiry $inquiry, string $locale): string
    {
        helper('money');

        $seller = self::isForSeller($mail);
        $link   = match (true) {
            $seller               => url_to('admin-inquiry-show', $inquiry->id),
            $mail === self::QUOTE => (new QuoteLinks())->pageUrl($inquiry),
            default               => null,
        };

        return view('IgniterShop\Inquiries\Views\Email\\' . $mail, [
            'inquiry' => $inquiry,
            'locale'  => $locale,
            'subject' => $this->subject($mail, $inquiry),
            'link'    => $link,
            'seller'  => $seller,
            'brand'   => $seller ? self::brand() : null,
        ], ['saveData' => false]);
    }

    private static function isForSeller(string $mail): bool
    {
        return in_array($mail, self::TO_SELLER, true);
    }

    /**
     * The seller's company name for the header of the e-mails to the seller,
     * else the shop name; the customer's e-mails show the shop's name.
     */
    private static function brand(): string
    {
        helper('setting');
        $name = setting('Seller.companyName');

        return is_string($name) && trim($name) !== '' ? trim($name) : (string) setting('Shop.name');
    }

    private static function assert(string $mail): void
    {
        if (! in_array($mail, self::MAILS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown inquiry mail "%s".', $mail));
        }
    }
}
