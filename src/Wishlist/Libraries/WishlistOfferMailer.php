<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Libraries;

use CodeIgniter\I18n\Time;
use CodeIgniter\Router\Exceptions\RouterException;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Models\DiscountModel;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Models\WishlistOfferModel;
use IgniterShop\Wishlist\Models\WishlistOfferRecipientModel;
use IgniterShop\Wishlist\Services\WishlistInsights;
use Michalsn\CodeIgniterSignedUrl\Config\Services as SignedUrlServices;
use RuntimeException;

/**
 * The e-mail offering a coupon for a product on the customer's wishlist,
 * through the e-mail queue (job `wishlist-offer`, WishlistOfferJob).
 *
 * Only customers with an account, marketing consent and the product on
 * their list get it, checked when it is queued and again when it is sent;
 * guests never. Each customer gets an offer once (wishlist_offer_recipients).
 * The e-mail carries a signed link that withdraws marketing consent, also
 * as List-Unsubscribe with one-click POST (RFC 8058).
 *
 * @internal
 * @no-final mocked in tests
 */
class WishlistOfferMailer
{
    public const string JOB = 'wishlist-offer';

    private readonly WishlistConfig $config;
    private readonly WishlistInsights $insights;

    public function __construct(?WishlistConfig $config = null, ?WishlistInsights $insights = null)
    {
        $this->config   = $config ?? config(WishlistConfig::class);
        $this->insights = $insights ?? new WishlistInsights();
    }

    /**
     * Queues the offer for every customer who may get it and has not yet.
     *
     * @return int e-mails queued
     */
    public function queueOffer(int $offerId): int
    {
        $offer = model(WishlistOfferModel::class, false)->find($offerId);

        if (! is_array($offer)) {
            return 0;
        }

        $db     = db_connect();
        $queued = 0;

        foreach ($this->insights->recipients((int) $offer['product_id']) as $recipient) {
            // The unique key makes a second queueing of the same customer a no-op
            $db->table('wishlist_offer_recipients')->ignore(true)->insert([
                'offer_id'    => $offerId,
                'customer_id' => $recipient['customer_id'],
                'locale'      => $recipient['locale'],
                'created_at'  => Time::now()->toDateTimeString(),
            ]);

            if ($db->affectedRows() < 1) {
                continue;
            }

            $result = service('queue')->push($this->config->mailQueue, self::JOB, ['offer_id' => $offerId, 'customer_id' => $recipient['customer_id']]);

            if (! $result->getStatus()) {
                log_message('error', 'Wishlist offer {offer}: could not queue customer {customer}: {error}', ['offer' => $offerId, 'customer' => $recipient['customer_id'], 'error' => (string) $result->getError()]);

                continue;
            }

            $queued++;
        }

        return $queued;
    }

    /**
     * Sends the offer to the customer, unless it went out already, the
     * customer withdrew consent, was erased or removed the product from
     * their list meanwhile, or the coupon can no longer be used.
     */
    public function send(int $offerId, int $customerId): bool
    {
        $recipients = model(WishlistOfferRecipientModel::class, false);
        $recipient  = $recipients->where('offer_id', $offerId)->where('customer_id', $customerId)->first();
        $offer      = model(WishlistOfferModel::class, false)->find($offerId);

        if (! is_array($recipient) || $recipient['sent_at'] !== null || ! is_array($offer)) {
            return false;
        }

        $productId = (int) $offer['product_id'];
        $customer  = model(CustomerModel::class, false)->find($customerId);
        $discount  = model(DiscountModel::class, false)->find((int) $offer['discount_id']);

        if (! $customer instanceof Customer || $customer->isAnonymised() || ! $customer->hasMarketingConsent() || ! $this->insights->mayEmail($customerId, $productId)) {
            return false;
        }

        if (! $discount instanceof Discount || ! in_array($discount->status(), [Discount::STATUS_ACTIVE, Discount::STATUS_SCHEDULED], true)) {
            return false;
        }

        $locale   = $this->locale($recipient['locale']);
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            $unsubscribe = SignedUrlServices::signedurl()->urlTo('wishlist-unsubscribe', $customerId);
            $product     = $this->product($productId, $locale);
            $subject     = lang('Wishlist.mail.subject', [$product['name']]);
            $email       = service('email');
            $email->clear(true);
            $email->setTo($customer->email)
                ->setSubject($subject)
                ->setMessage($this->render($discount, $product, $locale, $subject, $unsubscribe));
            $email->setHeader('List-Unsubscribe', '<' . $unsubscribe . '>');
            $email->setHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

            if (! $email->send(false)) {
                throw new RuntimeException('Wishlist offer ' . $offerId . ' for customer ' . $customerId . ' was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }

        $recipients->update($recipient['id'], ['sent_at' => Time::now()->toDateTimeString()]);

        return true;
    }

    /**
     * @param array{name: string, url: string} $product
     */
    public function render(Discount $discount, array $product, string $locale, string $subject, string $unsubscribeUrl): string
    {
        return view('IgniterShop\Wishlist\Views\Email\offer', [
            'discount'       => $discount,
            'product'        => $product,
            'locale'         => $locale,
            'subject'        => $subject,
            'unsubscribeUrl' => $unsubscribeUrl,
            'seller'         => $this->seller(),
        ], ['saveData' => false]);
    }

    /**
     * The product's name and storefront URL in the locale.
     *
     * @return array{name: string, url: string}
     */
    private function product(int $productId, string $locale): array
    {
        $db      = db_connect();
        $default = config('App')->defaultLocale;
        $row     = $db->table('products p')
            ->select('COALESCE(t.name, td.name) AS name, COALESCE(t.slug, td.slug) AS slug')
            ->join('product_translations t', 't.product_id = p.id AND t.locale = ' . $db->escape($locale), 'left')
            ->join('product_translations td', 'td.product_id = p.id AND td.locale = ' . $db->escape($default), 'left')
            ->where('p.id', $productId)
            ->get()
            ->getRowArray() ?? [];

        $slug = (string) ($row['slug'] ?? '');

        try {
            // The storefront (Shop domain) names the product route
            $url = $slug === '' ? site_url() : url_to('shop-product', $slug);
        } catch (RouterException) {
            $url = site_url();
        }

        return [
            'name' => (string) ($row['name'] ?? ''),
            'url'  => $url,
        ];
    }

    private function locale(mixed $locale): string
    {
        $supported = config('App')->supportedLocales;

        return is_string($locale) && in_array($locale, $supported, true) ? $locale : config('App')->defaultLocale;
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
