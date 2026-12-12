<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Shop\Exceptions\SiteImageException;
use IgniterShop\Shop\Libraries\ImageUploads;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Shop\Services\SiteImages;

/**
 * Settings › Shop: the shop's name, description, home page title, return
 * period, shipping note and the logos of the storefront and the admin.
 */
class ShopSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new ShopSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new ShopSettings();
        // getPost() with a list returns null for what was not posted: leave those out
        $posted  = array_filter((array) $this->request->getPost([...ShopSettings::FIELDS, 'adminLogo', 'adminLogoDark']), static fn (mixed $value): bool => $value !== null);
        $values  = $settings->normalize($posted);
        $uploads = new ImageUploads($this->request);
        $errors  = [];

        foreach (['logo', 'shareImage', 'adminLogo', 'adminLogoDark'] as $field) {
            try {
                $path = $uploads->take('uploads.' . $field);
            } catch (SiteImageException $e) {
                $errors[$field] = $e->getMessage();

                continue;
            }

            if ($path !== null) {
                $values[$field] = $path;
            }
        }

        if (! $this->validateData($values, $settings->rules())) {
            $errors = [...$this->validator->getErrors(), ...$errors];
        }

        if ($errors !== []) {
            return $this->form($values, $errors);
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-shop-settings'))->with('message', lang('Shop.admin.saved'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Shop\Views\Admin\settings', [
            'form'   => $form,
            'errors' => $errors,
            'images' => new SiteImages(),
        ]);
    }
}
