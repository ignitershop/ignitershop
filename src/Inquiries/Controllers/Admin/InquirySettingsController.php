<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Inquiries\Services\InquirySettings;

/**
 * Requests › Settings: the budget of accepted requests and how long their
 * photos are kept.
 */
class InquirySettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new InquirySettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new InquirySettings();
        $values   = $settings->normalize((array) $this->request->getPost());

        if (! $this->validateData($values, $settings->rules())) {
            return $this->form($values, $this->validator->getErrors());
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-inquiry-settings'))->with('message', lang('Inquiries.settings.saved'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Inquiries\Views\Admin\settings', ['form' => $form, 'errors' => $errors]);
    }
}
