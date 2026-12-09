<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Cart\Services\CartReminderSettings;
use IgniterShop\Core\Controllers\BaseController;

/**
 * Marketing › Cart reminders: turn them on and set the timing.
 */
class CartReminderSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new CartReminderSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new CartReminderSettings();
        $values   = $settings->normalize((array) $this->request->getPost());
        $errors   = $this->validateData($values, $settings->rules()) ? [] : $this->validator->getErrors();

        if ($errors === [] && (int) $values['maxAgeHours'] < (int) $values['delayHours']) {
            $errors['maxAgeHours'] = lang('Cart.reminder.admin.maxAgeTooShort');
        }

        if ($errors !== []) {
            return $this->form($values, $errors);
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-cart-reminders'))->with('message', lang('Cart.reminder.admin.saved'));
    }

    /**
     * @param array<string, bool|int|string> $form
     * @param array<string, string>          $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Cart\Views\Admin\reminders', [
            'form'   => $form,
            'errors' => $errors,
        ]);
    }
}
