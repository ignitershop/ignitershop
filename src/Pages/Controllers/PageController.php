<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageView;
use IgniterShop\Shop\ViewModels\PageMeta;

/**
 * A published content page. An unknown or unpublished slug is a 404; a
 * default-locale slug opened in a locale with its own slug redirects there.
 */
class PageController extends BaseController
{
    public function show(string $slug): RedirectResponse|string
    {
        $page = (new PageService())->publishedBySlug($slug, $this->request->getLocale());

        if (! $page instanceof PageView) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($page->slug !== $slug) {
            return redirect()->to(url_to('page', $page->slug), 301);
        }

        $canonical = url_to('page', $page->slug);

        return view('IgniterShop\Pages\Views\Shop\page', [
            'page' => $page,
            // The Shop head partial writes the description, canonical URL, Open Graph and Twitter tags
            'meta' => new PageMeta($page->documentTitle((string) setting('Shop.name'), $this->request->getLocale()), $page->description(), $canonical, socialTitle: $page->title),
        ]);
    }
}
