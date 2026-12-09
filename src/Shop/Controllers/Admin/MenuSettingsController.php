<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Shop\Services\MenuSettings;

/**
 * Settings › Menu: the links in the storefront header.
 */
class MenuSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new MenuSettings())->entries());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new MenuSettings();
        $items    = $this->request->getPost('items');
        $entries  = $settings->normalize(is_array($items) ? $items : []);
        $errors   = $settings->validate($entries);

        if ($errors !== []) {
            return $this->form($entries, $errors);
        }

        $settings->save($entries);

        return redirect()->to(url_to('admin-menu-settings'))->with('message', lang('Shop.menuAdmin.saved'));
    }

    /**
     * @param list<array{label: string, url: string, side: string, categories: bool}> $entries
     * @param array<string, string>                                                   $errors
     */
    private function form(array $entries, array $errors = []): string
    {
        $rows = array_pad($entries, max(MenuSettings::ROWS, count($entries) + 1), ['label' => '', 'url' => '', 'side' => 'left', 'categories' => false]);

        return view('IgniterShop\Shop\Views\Admin\menu', [
            'rows'   => $rows,
            'errors' => $errors,
        ]);
    }
}
