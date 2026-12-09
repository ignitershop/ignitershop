<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\PaymentMethodValidationException;
use IgniterShop\Payments\Models\PaymentMethodModel;
use IgniterShop\Payments\Services\PaymentMethodAdmin;
use IgniterShop\Shipping\Services\ShippingService;

/**
 * Payment methods: list, create and edit (names and descriptions per
 * locale, fee, driver, order, active, and the shipping methods it can be
 * combined with). There is no delete: carts and orders refer to a method
 * by its code, so a method is switched off instead.
 *
 * Amounts are typed in euros and stored in cents (Catalog's Money).
 */
class PaymentMethodController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    public function index(): string
    {
        return view('IgniterShop\Payments\Views\Admin\index', [
            'methods'  => model(PaymentMethodModel::class, false)->findAllForAdmin(),
            'drivers'  => PaymentMethodAdmin::drivers(),
            'shipping' => (new ShippingService())->methodNames(),
        ]);
    }

    public function new(): string
    {
        return $this->form(null, [
            'code'                   => '',
            'driver'                 => array_key_first(PaymentMethodAdmin::drivers()) ?? '',
            'fee'                    => '0,00',
            'position'               => '0',
            'is_active'              => '1',
            'restrict_shipping'      => '0',
            'allowed_shipping_codes' => [],
            'translations'           => $this->translationValues(null),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        $form = $this->posted();

        if (! $this->validateData($form, $this->rules(true))) {
            return $this->form(null, $form, $this->validator->getErrors());
        }

        try {
            $id = (new PaymentMethodAdmin())->create(['code' => $form['code'], ...$this->row($form)], $form['translations']);
        } catch (PaymentMethodValidationException $e) {
            return $this->form(null, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-payment-method-edit', $id))->with('message', lang('Payments.admin.created'));
    }

    public function edit(int $id): string
    {
        $method  = $this->findMethod($id);
        $allowed = $method->allowedShippingCodes();

        return $this->form($method, [
            'code'                   => $method->code,
            'driver'                 => $method->driverCode(),
            'fee'                    => Money::toEuros($method->feeGross()),
            'position'               => (string) $method->position,
            'is_active'              => $method->isActive() ? '1' : '0',
            'restrict_shipping'      => $allowed === null ? '0' : '1',
            'allowed_shipping_codes' => $allowed ?? [],
            'translations'           => $this->translationValues($method),
        ]);
    }

    public function update(int $id): RedirectResponse|string
    {
        $method = $this->findMethod($id);
        $form   = $this->posted();

        if (! $this->validateData($form, $this->rules(false))) {
            return $this->form($method, $form, $this->validator->getErrors());
        }

        try {
            (new PaymentMethodAdmin())->update($method, $this->row($form), $form['translations']);
        } catch (PaymentMethodValidationException $e) {
            return $this->form($method, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-payment-method-edit', $id))->with('message', lang('Payments.admin.updated'));
    }

    /**
     * The submitted form as trimmed strings; translations as locale =>
     * field => value, allowed shipping codes as a list of strings.
     *
     * @return array{code: string, driver: string, fee: string, position: string, is_active: string, restrict_shipping: string, allowed_shipping_codes: list<string>, translations: array<string, array<string, string>>}
     */
    private function posted(): array
    {
        $form = [];

        foreach (['code', 'driver', 'fee', 'position', 'is_active', 'restrict_shipping'] as $field) {
            $value        = $this->request->getPost($field);
            $form[$field] = is_string($value) ? trim($value) : '';
        }

        $posted       = $this->request->getPost('translations');
        $translations = [];

        foreach ($this->locales() as $locale) {
            foreach (PaymentMethodAdmin::TRANSLATED_FIELDS as $field) {
                $value = is_array($posted) && is_array($posted[$locale] ?? null) ? ($posted[$locale][$field] ?? '') : '';

                $translations[$locale][$field] = is_string($value) ? trim($value) : '';
            }
        }

        $codes = $this->request->getPost('allowed_shipping_codes');

        $form['is_active']              = $form['is_active'] === '1' ? '1' : '0';
        $form['restrict_shipping']      = $form['restrict_shipping'] === '1' ? '1' : '0';
        $form['allowed_shipping_codes'] = is_array($codes) ? array_values(array_filter($codes, is_string(...))) : [];
        $form['translations']           = $translations;

        return $form;
    }

    /**
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    private function rules(bool $creating): array
    {
        $rules = [
            'driver'   => ['label' => 'Payments.admin.fields.driver', 'rules' => 'required|max_length[50]'],
            'fee'      => ['label' => 'Payments.admin.fields.fee', 'rules' => 'required|euros'],
            'position' => ['label' => 'Payments.admin.fields.position', 'rules' => 'permit_empty|is_natural|less_than_equal_to[65535]'],
        ];

        if ($creating) {
            // Empty: PaymentMethodAdmin makes one from the name
            $rules['code'] = ['label' => 'Payments.admin.fields.code', 'rules' => 'permit_empty|max_length[50]|regex_match[/\A[a-z0-9_]+\z/]|is_unique[payment_methods.code]', 'errors' => [
                'regex_match' => 'Payments.admin.validation.code',
            ]];
        }

        foreach ($this->locales() as $locale) {
            $suffix = ' (' . strtoupper($locale) . ')';

            $rules['translations.' . $locale . '.name'] = [
                'label' => lang('Payments.admin.fields.name') . $suffix,
                'rules' => ($locale === $this->defaultLocale() ? 'required' : 'permit_empty') . '|max_length[100]',
            ];
            $rules['translations.' . $locale . '.description'] = [
                'label' => lang('Payments.admin.fields.description') . $suffix,
                'rules' => 'permit_empty|max_length[2000]',
            ];
        }

        return $rules;
    }

    /**
     * Validated form values to a method row. Without "only with selected
     * shipping methods" the method is allowed with all of them (null).
     *
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function row(array $form): array
    {
        return [
            'driver'                 => $form['driver'],
            'fee_gross'              => Money::toCents((string) $form['fee']),
            'allowed_shipping_codes' => $form['restrict_shipping'] === '1' ? $form['allowed_shipping_codes'] : null,
            'position'               => $form['position'] === '' ? 0 : (int) $form['position'],
            'is_active'              => $form['is_active'] === '1' ? 1 : 0,
        ];
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(?PaymentMethod $method, array $form, array $errors = []): string
    {
        return view('IgniterShop\Payments\Views\Admin\form', [
            'method'   => $method,
            'title'    => $method?->name() ?? lang('Payments.admin.new'),
            'form'     => $form,
            'errors'   => $errors,
            'locales'  => $this->locales(),
            'drivers'  => PaymentMethodAdmin::drivers(),
            'shipping' => (new ShippingService())->methodNames(),
            'action'   => $method === null ? url_to('admin-payment-method-create') : url_to('admin-payment-method-update', $method->id),
        ]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function translationValues(?PaymentMethod $method): array
    {
        /** @var array<string, object> $translations */
        $translations = $method === null ? [] : ($method->translations ?? []);
        $values       = [];

        foreach ($this->locales() as $locale) {
            foreach (PaymentMethodAdmin::TRANSLATED_FIELDS as $field) {
                $values[$locale][$field] = (string) ($translations[$locale]->{$field} ?? '');
            }
        }

        return $values;
    }

    /**
     * The shop's enabled languages, the default one first (Settings ›
     * Languages). A language switched off keeps its texts but is not offered.
     *
     * @return list<string>
     */
    private function locales(): array
    {
        return (new ShopLanguages())->enabled();
    }

    private function defaultLocale(): string
    {
        return config('App')->defaultLocale;
    }

    private function findMethod(int $id): PaymentMethod
    {
        $method = model(PaymentMethodModel::class, false)->withAllTranslations()->find($id);

        if (! $method instanceof PaymentMethod) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $method;
    }
}
