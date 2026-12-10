<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\SignedUrls;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Shop\Contracts\ProductSummaryProviderInterface;
use IgniterShop\Shop\ViewModels\ProductSummary;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Libraries\WishlistThrottle;
use IgniterShop\Wishlist\Services\WishlistInsights;
use IgniterShop\Wishlist\Services\WishlistService;
use Michalsn\CodeIgniterHtmx\HTTP\Response as HtmxResponse;
use Michalsn\CodeIgniterSignedUrl\Config\SignedUrl as SignedUrlConfig;
use Michalsn\CodeIgniterSignedUrl\Exceptions\SignedUrlException;
use Throwable;

/**
 * The storefront wishlist: the heart that saves or removes a product, the
 * list page, the count in the header and the unsubscribe link of offer
 * e-mails.
 *
 * The heart is a plain form that redirects back, and through htmx gets
 * the re-rendered button instead.
 */
class WishlistController extends BaseController
{
    /**
     * Where a heart is shown; each renders the button its own way.
     *
     * @var list<string>
     */
    public const array CONTEXTS = ['card', 'page', 'list'];

    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    private ?WishlistService $service = null;

    /**
     * GET wishlist
     */
    public function index(): RedirectResponse|string
    {
        // A signed-in customer has the list inside the account
        if (auth()->loggedIn()) {
            return redirect()->to(url_to('account-wishlist'));
        }

        $service = $this->service();
        $locale  = $this->request->getLocale();
        $cards   = $service->isAvailable() ? $this->summaries($service->savedProductIds(), $locale) : [];

        $this->response->setHeader('X-Robots-Tag', 'noindex');

        return view('IgniterShop\Wishlist\Views\Shop\index', [
            'available' => $service->isAvailable(),
            'loggedIn'  => auth()->loggedIn(),
            'items'     => array_map($this->item(...), $cards),
        ]);
    }

    /**
     * GET account/wishlist: the same list on the account layout.
     */
    public function account(): string
    {
        $service = $this->service();
        $cards   = $service->isAvailable() ? $this->summaries($service->savedProductIds(), $this->request->getLocale()) : [];

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');

        return view('IgniterShop\Wishlist\Views\Shop\account', [
            'active' => 'wishlist',
            'items'  => array_map($this->item(...), $cards),
        ]);
    }

    /**
     * Number of products on the visitor's list, as plain text. The header
     * reloads it on the `wishlist-updated` event. Never creates a list.
     */
    public function count(): string
    {
        $this->response->setHeader('Cache-Control', 'no-store')->setContentType('text/plain');

        return (string) $this->service()->count();
    }

    /**
     * POST wishlist/toggle (product_id, variant_id, context).
     */
    public function toggle(): ResponseInterface|string
    {
        $context   = (string) $this->request->getPost('context');
        $context   = in_array($context, self::CONTEXTS, true) ? $context : 'card';
        $productId = (string) $this->request->getPost('product_id');
        $variantId = (string) $this->request->getPost('variant_id');

        if (! ctype_digit($productId) || (int) $productId < 1 || ($variantId !== '' && ! ctype_digit($variantId))) {
            throw PageNotFoundException::forPageNotFound();
        }

        $service = $this->service();

        if (! $service->isAvailable()) {
            return $this->toLogin();
        }

        if (! WishlistThrottle::allow($this->request->getIPAddress(), (string) session_id())) {
            $this->response
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', (string) config(WishlistConfig::class)->changeSeconds)
                ->setHeader('X-Swap-Error', 'true');

            return $this->answer((int) $productId, $context, $service->isSaved((int) $productId), null, lang('Wishlist.errors.tooMany'));
        }

        try {
            $saved = $service->toggle((int) $productId, $variantId === '' ? null : (int) $variantId);
        } catch (WishlistException $e) {
            return $this->answer((int) $productId, $context, $service->isSaved((int) $productId), null, implode(' ', $e->getErrors()));
        }

        if ($this->response instanceof HtmxResponse) {
            $this->response->triggerClientEvent('wishlist-updated');
        }

        return $this->answer((int) $productId, $context, $saved, lang($saved ? 'Wishlist.saved' : 'Wishlist.removed'), null);
    }

    /**
     * GET wishlist/unsubscribe/{customer id}, signed: asks to confirm.
     */
    public function unsubscribe(int $customerId): string
    {
        $this->assertSigned();

        return view('IgniterShop\Wishlist\Views\Shop\unsubscribe', ['done' => false]);
    }

    /**
     * POST to the same signed URL, from the confirmation page or a mail
     * client's one-click unsubscribe: withdraws the customer's marketing
     * consent, which stops offers (and any other marketing).
     */
    public function confirmUnsubscribe(int $customerId): string
    {
        $this->assertSigned();

        try {
            (new CustomerService())->recordMarketingConsent($customerId, false);
        } catch (Throwable $e) {
            // An erased customer has nothing left to withdraw
            log_message('info', 'Wishlist unsubscribe for customer {id}: {error}', ['id' => $customerId, 'error' => $e->getMessage()]);
        }

        return view('IgniterShop\Wishlist\Views\Shop\unsubscribe', ['done' => true]);
    }

    /**
     * The re-rendered button (htmx) or a redirect back with the message.
     */
    private function answer(int $productId, string $context, bool $saved, ?string $message, ?string $error): ResponseInterface|string
    {
        if ($this->wantsFragment()) {
            $names = (new WishlistInsights())->names([$productId], $this->request->getLocale());

            // On the list page a removed product leaves the list
            if ($context === 'list' && ! $saved && $error === null) {
                return view('IgniterShop\Wishlist\Views\Shop\_removed', ['message' => (string) $message]);
            }

            return view('IgniterShop\Wishlist\Views\Shop\_button', [
                'productId' => $productId,
                'variantId' => null,
                'name'      => $names[$productId] ?? '',
                'saved'     => $saved,
                'context'   => $context,
                'available' => true,
                'message'   => $message,
                'error'     => $error,
                'refresh'   => true,
            ]);
        }

        $redirect = redirect()->back()->withCookies();

        return $error === null ? $redirect->with('message', $message) : $redirect->with('error', $error);
    }

    /**
     * A guest while guests may not keep a list: to the sign-in page.
     */
    private function toLogin(): ResponseInterface
    {
        if ($this->wantsFragment() && $this->response instanceof HtmxResponse) {
            session()->setFlashdata('message', lang('Wishlist.errors.signIn'));

            return $this->response->setHeader('HX-Redirect', url_to('login'));
        }

        return redirect()->route('login')->with('message', lang('Wishlist.errors.signIn'));
    }

    /**
     * The saved products a customer may see, in list order, from
     * Wishlist::$productSummaryProvider.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductSummary>
     */
    private function summaries(array $productIds, string $locale): array
    {
        $class    = config(WishlistConfig::class)->productSummaryProvider;
        $provider = $class === null ? null : new $class();

        return $provider instanceof ProductSummaryProviderInterface ? $provider->summaries($productIds, $locale) : [];
    }

    /**
     * What the list page shows of a product.
     *
     * @return array{id: int, name: string, url: string, image: array{src: string, srcset: string, alt: string, width: int, height: int}|null, price: string}
     */
    private function item(ProductSummary $product): array
    {
        $amount = format_money($product->price);

        return [
            'id'    => $product->id,
            'name'  => $product->name,
            'url'   => url_to('shop-product', $product->slug),
            'image' => $product->image === null ? null : [
                'src'    => $product->image->src,
                'srcset' => $product->image->jpegSrcset,
                'alt'    => $product->image->alt,
                'width'  => $product->image->width,
                'height' => $product->image->height,
            ],
            'price' => $product->priceVaries ? lang('Wishlist.page.priceFrom', [$amount]) : $amount,
        ];
    }

    /**
     * The unsubscribe link never expires; anything but a valid signature
     * is a 404.
     */
    private function assertSigned(): void
    {
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');

        if (! $this->request instanceof IncomingRequest || $this->request->getGet(config(SignedUrlConfig::class)->signatureKey) === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $valid = SignedUrls::verify($this->request);
        } catch (SignedUrlException) {
            $valid = false;
        }

        if (! $valid) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function service(): WishlistService
    {
        return $this->service ??= new WishlistService();
    }
}
