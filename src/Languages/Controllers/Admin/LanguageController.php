<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Languages\Services\TranslationCoverage;

/**
 * Settings › Languages: which languages the shop runs in, and what each
 * enabled one still lacks.
 */
class LanguageController extends BaseController
{
    public function index(): string
    {
        $languages = new ShopLanguages();

        return view('IgniterShop\Languages\Views\Admin\index', [
            'default'   => $languages->default(),
            'available' => $languages->available(),
            'enabled'   => $languages->enabled(),
            'coverage'  => (new TranslationCoverage(null, $languages))->enabled(),
        ]);
    }

    public function update(): RedirectResponse
    {
        $posted    = $this->request->getPost('locales');
        $languages = new ShopLanguages();
        $before    = $languages->additional();

        $languages->enable(is_array($posted) ? array_values(array_filter($posted, is_string(...))) : []);

        $added   = array_values(array_diff($languages->additional(), $before));
        $message = $added === []
            ? lang('Languages.saved')
            : lang('Languages.savedWithNew', [implode(', ', array_map(static fn (string $locale): string => LanguageNames::name($locale), $added))]);

        return redirect()->to(url_to('admin-languages'))->with('message', $message);
    }
}
