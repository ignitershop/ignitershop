<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Contracts\BusinessIdExamplesInterface;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Settings\Config\SellerForm;
use IgniterShop\Settings\Services\SellerSettings;

/**
 * The seller details: company, address, contact and bank account.
 *
 * An invalid form is re-rendered with the submitted values and the
 * errors, so the view only reads `$form` and `$errors`.
 */
class SettingsController extends BaseController
{
    public function edit(): string
    {
        return $this->form((new SellerSettings())->all());
    }

    public function update(): RedirectResponse|string
    {
        $settings = new SellerSettings();
        $values   = $settings->normalize((array) $this->request->getPost(SellerSettings::FIELDS));

        if (! $this->validateData($values, $settings->rules())) {
            return $this->form($values, $this->validator->getErrors());
        }

        $settings->save($values);

        return redirect()->to(url_to('admin-settings'))->with('message', lang('Settings.saved'));
    }

    /**
     * @param array<string, string|null> $form
     * @param array<string, string>      $errors
     */
    private function form(array $form, array $errors = []): string
    {
        $required = array_keys(array_filter(
            (new SellerSettings())->rules(),
            static fn (array $rule): bool => str_starts_with($rule['rules'], 'required'),
        ));

        return view('IgniterShop\Settings\Views\Admin\index', [
            'form'     => $form,
            'errors'   => $errors,
            'required' => $required,
            'examples' => $this->businessIdExamples($form['countryCode'] ?? null),
            'groups'   => [
                'company' => ['companyName', 'companyId', 'taxId', 'vatId'],
                'address' => ['street', 'city', 'zip', 'countryCode'],
                'contact' => ['email', 'phone'],
                'bank'    => ['iban', 'bic', 'bankBeneficiary'],
                'invoice' => ['tradeRegisterText', 'invoiceFooter'],
            ],
        ]);
    }

    /**
     * Placeholders of the business ids in the format of the seller's
     * country (Config\SellerForm::$businessIdExamples); none without a
     * provider, so the form shows its generic ones.
     *
     * @return array<string, string>
     */
    private function businessIdExamples(?string $countryCode): array
    {
        $class = config(SellerForm::class)->businessIdExamples;

        if ($class === null || ! is_a($class, BusinessIdExamplesInterface::class, true)) {
            return [];
        }

        $examples = (new $class())->examples($countryCode);

        return ['companyId' => $examples['company_id'], 'taxId' => $examples['tax_id'], 'vatId' => $examples['vat_id']];
    }
}
