<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Exceptions\InquiryException;
use IgniterShop\Inquiries\Libraries\QuoteLinks;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Tax\Exceptions\TaxException;
use IgniterShop\Tax\Services\TaxService;

/**
 * The quote page behind the signed link from the e-mail, and its
 * "Order": accepting the quote puts it into the visitor's cart. Both
 * need a valid signature; the public id alone opens nothing. A genuine link
 * past its expiry shows that the quote expired.
 *
 * The price is never taken from the request: the cart line is priced from
 * the quote (InquiryCartLines), and the form only names the quote revision
 * the customer saw, so a revised quote is never accepted unseen.
 */
class QuoteController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['form', 'money'];

    /**
     * GET quotes/{public id}?expires=…&signature=…
     */
    public function show(string $publicId): string
    {
        [$inquiry, $state] = $this->signedInquiry($publicId);

        return $this->page($inquiry, $state === QuoteLinks::EXPIRED);
    }

    /**
     * POST quotes/{public id}/accept?expires=…&signature=… (revision,
     * confirm). Rate limited per IP.
     */
    public function accept(string $publicId): RedirectResponse|string
    {
        [$inquiry, $state] = $this->signedInquiry($publicId);

        if ($state === QuoteLinks::EXPIRED) {
            return $this->page($inquiry, true);
        }

        $back = redirect()->to((new QuoteLinks())->pageUrl($inquiry));

        if ($this->request->getPost('confirm') !== '1') {
            return $back->with('errors', ['confirm' => $inquiry->text('errors.confirm')]);
        }

        $revision = $this->request->getPost('revision');
        $carts    = new CartService();

        try {
            (new InquiryService())->accept(
                $inquiry,
                is_string($revision) && ctype_digit($revision) ? (int) $revision : -1,
                $carts->currentOrCreate(),
            );
        } catch (InquiryException $e) {
            return $back->with('errors', $e->getErrors());
        }

        return redirect()->to(url_to('cart'))->with('message', $inquiry->text('quote.added'))->withCookies();
    }

    /**
     * @return array{Inquiry, string} the inquiry and QuoteLinks::VALID or EXPIRED
     */
    private function signedInquiry(string $publicId): array
    {
        $inquiry = model(InquiryModel::class, false)->findByPublicId($publicId);
        $state   = $this->request instanceof IncomingRequest ? (new QuoteLinks())->check($this->request) : QuoteLinks::INVALID;

        if (! $inquiry instanceof Inquiry || $state === QuoteLinks::INVALID || ! $inquiry->hasQuote()) {
            throw PageNotFoundException::forPageNotFound();
        }

        // The signed URL must not end up in a search index; the global
        // Referrer-Policy (same-origin) keeps it from other sites.
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');

        return [$inquiry, $state];
    }

    /**
     * The VAT rate of the quote's class, or null when it has none.
     */
    private static function vatRate(Inquiry $inquiry): ?string
    {
        if ($inquiry->tax_class_id === null) {
            return null;
        }

        try {
            return (new TaxService())->rateFor($inquiry->tax_class_id);
        } catch (TaxException) {
            return null;
        }
    }

    private function page(Inquiry $inquiry, bool $linkExpired): string
    {
        $flashErrors = session()->getFlashdata('errors');
        $vatPayer    = (new VatMode())->isVatPayer();
        $rate        = $vatPayer ? self::vatRate($inquiry) : null;

        $expired    = $linkExpired || ! $inquiry->isValidOn();
        $canAccept  = ! $expired && $inquiry->canBeAccepted();
        $canAddBack = ! $expired && $inquiry->canBeAddedAgain();

        return view('IgniterShop\Inquiries\Views\Shop\quote', [
            'inquiry'    => $inquiry,
            'expired'    => $expired && ! $inquiry->isOrdered(),
            'canAccept'  => $canAccept,
            'canAddBack' => $canAddBack,
            'acceptUrl'  => $canAccept || $canAddBack ? (new QuoteLinks())->acceptUrl($inquiry) : null,
            'vatPayer'   => $vatPayer,
            'vatRate'    => $rate,
            'errors'     => is_array($flashErrors) ? $flashErrors : [],
        ]);
    }
}
