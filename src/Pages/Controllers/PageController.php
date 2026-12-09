<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageView;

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

        return view('IgniterShop\Pages\Views\Shop\page', [
            'page'      => $page,
            'canonical' => url_to('page', $page->slug),
        ]);
    }
}
