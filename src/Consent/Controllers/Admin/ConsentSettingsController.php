<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Consent\Services\ConsentSettings;
use IgniterShop\Core\Controllers\BaseController;

/**
 * Marketing › Cookies and measuring.
 */
class ConsentSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new ConsentSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new ConsentSettings();
        $values   = $settings->normalize((array) $this->request->getPost(ConsentSettings::FIELDS));
        $errors   = $settings->errors($values);

        if ($errors !== []) {
            return $this->form($values, $errors);
        }

        $settings->save($values, $this->request->getPost('askAgain') === '1');

        return redirect()->to(url_to('admin-consent'))->with('message', lang('Consent.admin.saved'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Consent\Views\Admin\settings', [
            'form'    => $form,
            'errors'  => $errors,
            'version' => (new Tools())->version(),
            'records' => (new ConsentSettings())->recentRecords(),
        ]);
    }
}
