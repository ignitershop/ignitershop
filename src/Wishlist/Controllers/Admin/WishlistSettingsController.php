<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Wishlist\Services\WishlistSettings;

/**
 * Marketing › Wishlists › Settings: guests and the size of a list.
 */
class WishlistSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new WishlistSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new WishlistSettings();
        $values   = $settings->normalize((array) $this->request->getPost());

        if (! $this->validateData($values, $settings->rules())) {
            return $this->form($values, $this->validator->getErrors());
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-wishlist-settings'))->with('message', lang('Wishlist.admin.settings.saved'));
    }

    /**
     * @param array<string, bool|int|string> $form
     * @param array<string, string>          $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Wishlist\Views\Admin\settings', [
            'form'   => $form,
            'errors' => $errors,
        ]);
    }
}
