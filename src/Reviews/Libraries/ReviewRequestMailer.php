<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Services\ReviewService;
use Michalsn\CodeIgniterSignedUrl\Config\Services as SignedUrlServices;
use RuntimeException;

/**
 * The e-mail asking for a review of a sent order, through the e-mail queue
 * (job `review-request`, ReviewRequestJob). It links to the order's review
 * page (signed) and lets the customer withdraw marketing consent with one
 * signed link, also offered as List-Unsubscribe.
 *
 * @internal
 */
final readonly class ReviewRequestMailer
{
    public const string JOB = 'review-request';

    private ReviewsConfig $config;

    public function __construct(?ReviewsConfig $config = null)
    {
        $this->config = $config ?? ReviewsConfig::current();
    }

    public function queue(int $orderId): bool
    {
        $result = service('queue')->push($this->config->mailQueue, self::JOB, ['order_id' => $orderId]);

        if (! $result->getStatus()) {
            log_message('error', 'Review request: could not queue order {id}: {error}', ['id' => $orderId, 'error' => (string) $result->getError()]);

            return false;
        }

        return true;
    }

    /**
     * Sends the request, unless the order can no longer be reviewed, the
     * customer withdrew consent meanwhile, or everything is reviewed.
     */
    public function send(int $orderId): bool
    {
        $order = model(OrderModel::class, false)->find($orderId);

        if (! $order instanceof Order || ! ReviewService::canReview($order)) {
            return false;
        }

        $customer = model(CustomerModel::class, false)->find($order->customer_id);

        if (! $customer instanceof Customer || $customer->isAnonymised() || ($this->config->requireMarketingConsent && ! $customer->hasMarketingConsent())) {
            return false;
        }

        $open = array_filter((new ReviewService($this->config))->reviewable($order), static fn (array $line): bool => $line['review'] === null);

        if ($open === []) {
            return false;
        }

        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($order->locale);

        try {
            $unsubscribe = SignedUrlServices::signedurl()->urlTo('reviews-unsubscribe', (int) $customer->id);
            $email       = service('email');
            $email->clear(true);
            $email->setTo($order->email)
                ->setSubject(lang('Reviews.request.subject', [$order->number]))
                ->setMessage($this->render($order, $unsubscribe));
            $email->setHeader('List-Unsubscribe', '<' . $unsubscribe . '>');

            if (! $email->send(false)) {
                throw new RuntimeException('Review request for order ' . $order->number . ' was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }

        return true;
    }

    public function render(Order $order, string $unsubscribeUrl): string
    {
        return view('IgniterShop\Reviews\Views\Email\request', [
            'order'          => $order,
            'reviewUrl'      => (new ReviewLinks($this->config))->signedUrl($order),
            'unsubscribeUrl' => $unsubscribeUrl,
            'seller'         => $this->seller(),
        ], ['saveData' => false]);
    }

    /**
     * @return array<string, string>
     */
    private function seller(): array
    {
        $seller = [];

        foreach (['companyName', 'street', 'zip', 'city', 'companyId', 'taxId', 'vatId', 'email', 'phone'] as $field) {
            $value = setting('Seller.' . $field);

            if (is_string($value) && trim($value) !== '') {
                $seller[$field] = trim($value);
            }
        }

        return $seller;
    }
}
