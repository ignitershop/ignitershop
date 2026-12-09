<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Exceptions\ReviewException;
use IgniterShop\Reviews\Libraries\ReviewLinks;
use IgniterShop\Reviews\Libraries\ReviewPhotoViews;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Services\ReviewService;
use Throwable;

/**
 * The storefront side of reviews: the review page of an order (signed link
 * or the signed-in owner), "show more" on the product page, and
 * withdrawing marketing consent from a review request e-mail.
 */
class ReviewController extends BaseController
{
    /**
     * GET review/{order public id}.
     */
    public function show(string $publicId): ResponseInterface|string
    {
        $access = $this->access($publicId);

        if ($access === ReviewLinks::EXPIRED) {
            return $this->response->setStatusCode(410)->setBody(view('IgniterShop\Reviews\Views\Shop\expired'));
        }

        return $this->page($access);
    }

    /**
     * POST review/{order public id}: one line of the order. htmx gets the
     * line's card back, anyone else a redirect to the page.
     */
    public function submit(string $publicId): RedirectResponse|ResponseInterface|string
    {
        $order = $this->access($publicId);

        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        $service = new ReviewService();
        $itemId  = (int) $this->request->getPost('order_item_id');
        $errors  = [];
        $review  = null;

        try {
            $review = $service->submit($order, $itemId, (array) $this->request->getPost(['rating', 'title', 'body', 'name']), $this->request->getIPAddress(), $this->uploadedPhotos());
        } catch (ReviewException $e) {
            $errors = $e->getErrors();
        }

        if ($this->wantsFragment()) {
            foreach ($service->reviewable($order) as $line) {
                if ((int) $line['item']->id === $itemId) {
                    return view('IgniterShop\Reviews\Views\Shop\_order_line', [
                        'line'      => $line,
                        'action'    => (string) current_url(true),
                        'name'      => ReviewService::suggestedName($order),
                        'input'     => $errors === [] ? [] : (array) $this->request->getPost(),
                        'errors'    => $errors,
                        'justSent'  => $review !== null,
                        'live'      => $review?->isApproved() ?? false,
                        'maxPhotos' => ReviewsConfig::current()->maxPhotos,
                    ]);
                }
            }

            return $this->response->setStatusCode(422)->setBody(implode(' ', $errors));
        }

        $redirect = redirect()->to((string) current_url(true));

        return $errors === []
            ? $redirect->with('message', lang($review?->isApproved() === true ? 'Reviews.order.thanksLive' : 'Reviews.order.thanks'))
            : $redirect->with('error', implode(' ', $errors));
    }

    /**
     * GET reviews/product/{id}?page=: the next page of a product's
     * published reviews, for the "show more" button. Only for a product the
     * storefront shows, so a draft or archived one cannot be found through
     * its reviews.
     */
    public function more(int $productId): string
    {
        if (! model(ProductModel::class, false)->active()->find($productId) instanceof Product) {
            throw PageNotFoundException::forPageNotFound();
        }

        $config = config(ReviewsConfig::class);
        $page   = max(2, (int) $this->request->getGet('page'));

        $reviews = model(ReviewModel::class, false)->approvedFor($productId, $config->perPage + 1, ($page - 1) * $config->perPage);

        return view('IgniterShop\Reviews\Views\Shop\_list', [
            'reviews'   => $reviews,
            'photos'    => ReviewPhotoViews::of($reviews),
            'perPage'   => $config->perPage,
            'productId' => $productId,
            'page'      => $page,
        ]);
    }

    /**
     * GET reviews/unsubscribe/{customer id}, signed: asks to confirm.
     */
    public function unsubscribe(int $customerId): string
    {
        $this->assertSigned();

        return view('IgniterShop\Reviews\Views\Shop\unsubscribe', ['done' => false]);
    }

    /**
     * POST to the same signed URL: withdraws the customer's marketing
     * consent, which stops review requests (and any other marketing).
     */
    public function confirmUnsubscribe(int $customerId): string
    {
        $this->assertSigned();

        try {
            (new CustomerService())->recordMarketingConsent($customerId, false);
        } catch (Throwable $e) {
            // An erased customer has nothing left to withdraw
            log_message('info', 'Review unsubscribe for customer {id}: {error}', ['id' => $customerId, 'error' => $e->getMessage()]);
        }

        return view('IgniterShop\Reviews\Views\Shop\unsubscribe', ['done' => true]);
    }

    /**
     * The chosen photos as readable temporary files. An empty file input
     * sends one empty entry, which is skipped; a file the server refused
     * (too large for PHP) is an error.
     *
     * @return list<string>
     *
     * @throws ReviewException
     */
    private function uploadedPhotos(): array
    {
        $files = [];

        foreach ($this->request->getFileMultiple('photos') ?? [] as $file) {
            if ($file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if (! $file->isValid() || $file->hasMoved()) {
                throw ReviewException::forKey('photos', 'photoRefused');
            }

            $files[] = $file->getTempName();
        }

        return $files;
    }

    /**
     * The order when the visitor may review it, ReviewLinks::EXPIRED for a
     * genuine expired link; anything else is a 404.
     */
    private function access(string $publicId): Order|string
    {
        $order  = model(OrderModel::class, false)->findByPublicId($publicId);
        $userId = auth()->id();

        if (! $order instanceof Order || ! $this->request instanceof IncomingRequest) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($order->belongsToUser($userId === null ? null : (int) $userId)) {
            return $order;
        }

        $check = (new ReviewLinks())->check($this->request);

        return match ($check) {
            ReviewLinks::VALID   => $order,
            ReviewLinks::EXPIRED => ReviewLinks::EXPIRED,
            default              => throw PageNotFoundException::forPageNotFound(),
        };
    }

    private function page(Order|string $order): string
    {
        if (! $order instanceof Order) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');

        $canReview = ReviewService::canReview($order);

        return view('IgniterShop\Reviews\Views\Shop\order', [
            'order'     => $order,
            'canReview' => $canReview,
            'lines'     => $canReview ? (new ReviewService())->reviewable($order) : [],
            'action'    => (string) current_url(true),
            'name'      => ReviewService::suggestedName($order),
            'maxPhotos' => ReviewsConfig::current()->maxPhotos,
        ]);
    }

    private function assertSigned(): void
    {
        if (! $this->request instanceof IncomingRequest || (new ReviewLinks())->check($this->request) !== ReviewLinks::VALID) {
            throw PageNotFoundException::forPageNotFound();
        }
    }
}
