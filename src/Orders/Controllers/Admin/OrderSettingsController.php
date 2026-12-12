<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Orders\Services\OrderSettings;

/**
 * Orders › Settings: how long an unpaid prepayment order is kept and how
 * long order links stay valid.
 */
class OrderSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new OrderSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new OrderSettings();
        $values   = $settings->normalize((array) $this->request->getPost());

        if (! $this->validateData($values, $settings->rules())) {
            return $this->form(array_merge($settings->all(), $values), $this->validator->getErrors());
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-order-settings'))->with('message', lang('Orders.settings.saved'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Orders\Views\Admin\settings', ['form' => $form, 'errors' => $errors]);
    }
}
