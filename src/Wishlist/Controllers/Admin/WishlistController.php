<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;
use IgniterShop\Wishlist\Exceptions\WishlistException;
use IgniterShop\Wishlist\Models\WishlistOfferModel;
use IgniterShop\Wishlist\Services\WishlistInsights;
use IgniterShop\Wishlist\Services\WishlistOffers;

/**
 * Marketing › Wishlists: products ranked by how many lists hold them, and
 * a discount offer for one of them (a coupon, optionally e-mailed to the
 * customers who may get it). The offer form opens in place under the row
 * over htmx, or as its own page without JavaScript.
 */
class WishlistController extends BaseController
{
    /**
     * GET admin/wishlist?period=&page=
     */
    public function index(): string
    {
        $config   = config(WishlistConfig::class);
        $period   = (int) $this->request->getGet('period');
        $period   = in_array($period, $config->periods, true) && $this->request->getGet('period') !== null ? $period : $config->periods[0];
        $page     = max(1, (int) $this->request->getGet('page'));
        $result   = (new WishlistInsights())->ranking($period, $page, $config->adminPerPage, $this->locale());
        $canEdit  = auth()->user()?->can('catalog.manage') === true;
        $canOffer = auth()->user()?->can('discounts.manage') === true;

        $data = [
            'rows'      => $result['rows'],
            'total'     => $result['total'],
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $config->adminPerPage)),
            'period'    => $period,
            'periods'   => $config->periods,
            'canEdit'   => $canEdit,
            'canOffer'  => $canOffer,
            'offset'    => ($page - 1) * $config->adminPerPage,
        ];

        return view($this->wantsFragment() ? 'IgniterShop\Wishlist\Views\Admin\_table' : 'IgniterShop\Wishlist\Views\Admin\index', $data);
    }

    /**
     * GET admin/wishlist/products/{id}/offer: the offer form, in place
     * (htmx) or as a page.
     */
    public function offer(int $productId): string
    {
        return $this->form($productId, (new WishlistOffers())->defaults());
    }

    /**
     * POST admin/wishlist/products/{id}/offer
     */
    public function createOffer(int $productId): RedirectResponse|string
    {
        $offers = new WishlistOffers();
        $input  = $offers->normalize((array) $this->request->getPost());
        $userId = auth()->id();

        $this->product($productId);

        try {
            $result = $offers->create($productId, $input, $userId === null ? null : (int) $userId);
        } catch (WishlistException $e) {
            return $this->form($productId, $input, $e->getErrors());
        }

        $message = $result['queued'] > 0
            ? lang('Wishlist.offer.createdAndQueued', [$result['code'], $result['queued']])
            : lang('Wishlist.offer.created', [$result['code']]);

        if ($this->wantsFragment()) {
            return view('IgniterShop\Wishlist\Views\Admin\_offer_done', [
                'productId'  => $productId,
                'message'    => $message,
                'discountId' => $result['discount_id'],
            ]) . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => $message]);
        }

        return redirect()->to(url_to('admin-wishlist'))->with('message', $message);
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function form(int $productId, array $form, array $errors = []): string
    {
        $insights = new WishlistInsights();
        $data     = [
            'productId' => $productId,
            'name'      => $this->product($productId),
            'form'      => $form,
            'errors'    => $errors,
            'types'     => array_map(DiscountType::from(...), WishlistOffers::TYPES),
            'lists'     => $insights->countForProduct($productId),
            'reachable' => $insights->reachable([$productId])[$productId] ?? 0,
            'previous'  => model(WishlistOfferModel::class, false)->latestFor($productId),
        ];

        if (! $this->wantsFragment()) {
            return view('IgniterShop\Wishlist\Views\Admin\offer', $data);
        }

        // A refused submit also refreshes the CSRF fields of the page
        return view('IgniterShop\Wishlist\Views\Admin\_offer', $data)
            . ($errors === [] ? '' : view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'danger', 'message' => lang('Wishlist.offer.formHasErrors')]));
    }

    /**
     * The product's name; 404 for a product that does not exist.
     */
    private function product(int $productId): string
    {
        $name = (new WishlistInsights())->names([$productId], $this->locale())[$productId] ?? null;

        if ($name === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $name;
    }

    private function locale(): string
    {
        return config('App')->defaultLocale;
    }
}
