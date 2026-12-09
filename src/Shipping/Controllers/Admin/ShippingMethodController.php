<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\ShippingMethodValidationException;
use IgniterShop\Shipping\Libraries\Weight;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Services\ShippingMethodAdmin;

/**
 * Shipping methods: list, create and edit (names and descriptions per
 * locale, price, free-shipping threshold, cart constraints, driver, order,
 * active). There is no delete: carts, orders and payment rules refer to a
 * method by its code, so a method is switched off instead.
 *
 * Amounts are typed in euros and stored in cents (Catalog's Money).
 */
class ShippingMethodController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    public function index(): string
    {
        return view('IgniterShop\Shipping\Views\Admin\index', [
            'methods' => model(ShippingMethodModel::class, false)->findAllForAdmin(),
            'drivers' => ShippingMethodAdmin::drivers(),
        ]);
    }

    public function new(): string
    {
        return $this->form(null, [
            'code'          => '',
            'driver'        => array_key_first(ShippingMethodAdmin::drivers()) ?? '',
            'price'         => '0,00',
            'free_from'     => '',
            'min_order'     => '',
            'max_order'     => '',
            'max_weight_kg' => '',
            'countries'     => '',
            'tracking_url'  => '',
            'position'      => '0',
            'is_active'     => '1',
            'translations'  => $this->translationValues(null),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        $form = $this->posted();

        if (! $this->validateData($form, $this->rules(true))) {
            return $this->form(null, $form, $this->validator->getErrors());
        }

        try {
            $id = (new ShippingMethodAdmin())->create(['code' => $form['code'], ...$this->row($form)], $form['translations']);
        } catch (ShippingMethodValidationException $e) {
            return $this->form(null, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-shipping-method-edit', $id))->with('message', lang('Shipping.admin.created'));
    }

    public function edit(int $id): string
    {
        $method = $this->findMethod($id);

        return $this->form($method, [
            'code'          => $method->code,
            'driver'        => $method->driverCode(),
            'price'         => Money::toEuros($method->priceGross()),
            'free_from'     => self::euros($method->freeFromGross()),
            'min_order'     => self::euros($method->minOrderGross()),
            'max_order'     => self::euros($method->maxOrderGross()),
            'max_weight_kg' => $method->maxWeightGrams() === null ? '' : Weight::toKilograms($method->maxWeightGrams()),
            'countries'     => implode(', ', $method->countries() ?? []),
            'tracking_url'  => is_string($method->settings()['tracking_url'] ?? null) ? $method->settings()['tracking_url'] : '',
            'position'      => (string) $method->position,
            'is_active'     => $method->isActive() ? '1' : '0',
            'translations'  => $this->translationValues($method),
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
            (new ShippingMethodAdmin())->update($method, $this->row($form), $form['translations']);
        } catch (ShippingMethodValidationException $e) {
            return $this->form($method, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-shipping-method-edit', $id))->with('message', lang('Shipping.admin.updated'));
    }

    /**
     * The submitted form as trimmed strings; translations as locale => field => value.
     *
     * @return array{code: string, driver: string, price: string, free_from: string, min_order: string, max_order: string, max_weight_kg: string, countries: string, tracking_url: string, position: string, is_active: string, translations: array<string, array<string, string>>}
     */
    private function posted(): array
    {
        $form = [];

        foreach (['code', 'driver', 'price', 'free_from', 'min_order', 'max_order', 'max_weight_kg', 'countries', 'tracking_url', 'position', 'is_active'] as $field) {
            $value        = $this->request->getPost($field);
            $form[$field] = is_string($value) ? trim($value) : '';
        }

        $posted       = $this->request->getPost('translations');
        $translations = [];

        foreach ($this->locales() as $locale) {
            foreach (ShippingMethodAdmin::TRANSLATED_FIELDS as $field) {
                $value = is_array($posted) && is_array($posted[$locale] ?? null) ? ($posted[$locale][$field] ?? '') : '';

                $translations[$locale][$field] = is_string($value) ? trim($value) : '';
            }
        }

        $form['countries']    = strtoupper($form['countries']);
        $form['is_active']    = $form['is_active'] === '1' ? '1' : '0';
        $form['translations'] = $translations;

        return $form;
    }

    /**
     * @return array<string, array{label: string, rules: string, errors?: array<string, string>}>
     */
    private function rules(bool $creating): array
    {
        $rules = [
            'driver'        => ['label' => 'Shipping.admin.fields.driver', 'rules' => 'required|max_length[50]'],
            'price'         => ['label' => 'Shipping.admin.fields.price', 'rules' => 'required|euros'],
            'free_from'     => ['label' => 'Shipping.admin.fields.free_from', 'rules' => 'permit_empty|euros'],
            'min_order'     => ['label' => 'Shipping.admin.fields.min_order', 'rules' => 'permit_empty|euros'],
            'max_order'     => ['label' => 'Shipping.admin.fields.max_order', 'rules' => 'permit_empty|euros'],
            'max_weight_kg' => ['label' => 'Shipping.admin.fields.max_weight_kg', 'rules' => 'permit_empty|max_length[20]|regex_match[/\A\d{1,6}(?:[.,]\d{1,3})?\z/]', 'errors' => [
                'regex_match' => 'Shipping.admin.validation.weight',
            ]],
            'countries' => ['label' => 'Shipping.admin.fields.countries', 'rules' => 'permit_empty|max_length[500]|regex_match[/\A[A-Z]{2}([\s,;]+[A-Z]{2})*\z/]', 'errors' => [
                'regex_match' => 'Shipping.admin.validation.countries',
            ]],
            'tracking_url' => ['label' => 'Shipping.admin.fields.tracking_url', 'rules' => 'permit_empty|max_length[500]'],
            'position'     => ['label' => 'Shipping.admin.fields.position', 'rules' => 'permit_empty|is_natural|less_than_equal_to[65535]'],
        ];

        if ($creating) {
            // Empty: ShippingMethodAdmin makes one from the name
            $rules['code'] = ['label' => 'Shipping.admin.fields.code', 'rules' => 'permit_empty|max_length[50]|regex_match[/\A[a-z0-9_]+\z/]|is_unique[shipping_methods.code]', 'errors' => [
                'regex_match' => 'Shipping.admin.validation.code',
            ]];
        }

        foreach ($this->locales() as $locale) {
            $suffix = ' (' . strtoupper($locale) . ')';

            $rules['translations.' . $locale . '.name'] = [
                'label' => lang('Shipping.admin.fields.name') . $suffix,
                'rules' => ($locale === $this->defaultLocale() ? 'required' : 'permit_empty') . '|max_length[100]',
            ];
            $rules['translations.' . $locale . '.description'] = [
                'label' => lang('Shipping.admin.fields.description') . $suffix,
                'rules' => 'permit_empty|max_length[2000]',
            ];
        }

        return $rules;
    }

    /**
     * Validated form values to a method row (cents, grams, country list).
     *
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     *
     * @throws ShippingMethodValidationException when the order value range is upside down
     *                                           or the tracking link template is not an https URL with {number}
     */
    private function row(array $form): array
    {
        $min = Money::toCentsOrNull((string) $form['min_order']);
        $max = Money::toCentsOrNull((string) $form['max_order']);

        if ($min !== null && $max !== null && $min > $max) {
            throw ShippingMethodValidationException::withErrors(['max_order' => lang('Shipping.admin.validation.orderRange')]);
        }

        $tracking = (string) $form['tracking_url'];

        if ($tracking !== '' && ! self::isTrackingTemplate($tracking)) {
            throw ShippingMethodValidationException::withErrors(['tracking_url' => lang('Shipping.admin.validation.trackingUrl')]);
        }

        $countries = preg_split('/[\s,;]+/', (string) $form['countries'], -1, PREG_SPLIT_NO_EMPTY);

        return [
            'driver'          => $form['driver'],
            'price_gross'     => Money::toCents((string) $form['price']),
            'free_from_gross' => Money::toCentsOrNull((string) $form['free_from']),
            'min_order_gross' => $min,
            'max_order_gross' => $max,
            'max_weight_g'    => $form['max_weight_kg'] === '' ? null : Weight::toGrams((string) $form['max_weight_kg']),
            'countries'       => array_values(array_unique($countries === false ? [] : $countries)),
            'tracking_url'    => $tracking === '' ? null : $tracking,
            'position'        => $form['position'] === '' ? 0 : (int) $form['position'],
            'is_active'       => $form['is_active'] === '1' ? 1 : 0,
        ];
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(?ShippingMethod $method, array $form, array $errors = []): string
    {
        return view('IgniterShop\Shipping\Views\Admin\form', [
            'method'  => $method,
            'title'   => $method?->name() ?? lang('Shipping.admin.new'),
            'form'    => $form,
            'errors'  => $errors,
            'locales' => $this->locales(),
            'drivers' => ShippingMethodAdmin::drivers(),
            'action'  => $method === null ? url_to('admin-shipping-method-create') : url_to('admin-shipping-method-update', $method->id),
        ]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function translationValues(?ShippingMethod $method): array
    {
        /** @var array<string, object> $translations */
        $translations = $method === null ? [] : ($method->translations ?? []);
        $values       = [];

        foreach ($this->locales() as $locale) {
            foreach (ShippingMethodAdmin::TRANSLATED_FIELDS as $field) {
                $values[$locale][$field] = (string) ($translations[$locale]->{$field} ?? '');
            }
        }

        return $values;
    }

    /**
     * An https link with the {number} placeholder, e.g.
     * https://tracking.example.com/?id={number}; Orders fills it in.
     */
    private static function isTrackingTemplate(string $template): bool
    {
        $url = str_replace('{number}', 'Z123', $template);

        return str_contains($template, '{number}')
            && str_starts_with(strtolower($template), 'https://')
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private static function euros(?int $cents): string
    {
        return $cents === null ? '' : Money::toEuros($cents);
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

    private function findMethod(int $id): ShippingMethod
    {
        $method = model(ShippingMethodModel::class, false)->withAllTranslations()->find($id);

        if (! $method instanceof ShippingMethod) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $method;
    }
}
