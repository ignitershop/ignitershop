<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Reviews\Services\ReviewSettings;

/**
 * Marketing › Reviews › Settings: publishing and review requests.
 */
class ReviewSettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new ReviewSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new ReviewSettings();
        $values   = $settings->normalize((array) $this->request->getPost());
        $errors   = $this->validateData($values, $settings->rules()) ? [] : $this->validator->getErrors();

        if ($errors === [] && (int) $values['requestMaxAgeDays'] <= (int) $values['requestDelayDays']) {
            $errors['requestMaxAgeDays'] = lang('Reviews.admin.maxAgeTooShort');
        }

        if ($errors !== []) {
            return $this->form($values, $errors);
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-review-settings'))->with('message', lang('Reviews.admin.saved'));
    }

    /**
     * @param array<string, bool|int|string> $form
     * @param array<string, string>          $errors
     */
    private function form(array $form, array $errors = []): string
    {
        return view('IgniterShop\Reviews\Views\Admin\settings', ['form' => $form, 'errors' => $errors]);
    }
}
