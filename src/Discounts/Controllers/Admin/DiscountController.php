<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Discounts\Config\Discounts as DiscountsConfig;
use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;
use IgniterShop\Discounts\Exceptions\DiscountValidationException;
use IgniterShop\Discounts\Libraries\DiscountMath;
use IgniterShop\Discounts\Models\DiscountModel;
use IgniterShop\Discounts\Services\DiscountAdmin;
use IgniterShop\Discounts\Services\DiscountUsage;
use IgniterShop\Languages\Services\ShopLanguages;

/**
 * Discounts: the list (search and filters through htmx), create and edit
 * with usage statistics. There is no delete: orders keep a snapshot and
 * the usage rows refer to the rule, so a discount is switched off instead.
 *
 * Money is typed in euros and stored in cents (Catalog's Money),
 * percentages are stored in basis points.
 */
class DiscountController extends BaseController
{
    private const string DATETIME_INPUT = 'Y-m-d\TH:i';

    /**
     * @var list<string>
     */
    protected $helpers = ['money', 'form'];

    /**
     * GET admin/discounts?q=&status=&type=&page=
     */
    public function index(): string
    {
        $q      = trim((string) $this->request->getGet('q'));
        $q      = mb_substr($q, 0, 100);
        $status = (string) $this->request->getGet('status');
        $status = in_array($status, Discount::STATUSES, true) ? $status : '';
        $type   = (string) $this->request->getGet('type');
        $type   = DiscountType::tryFrom($type) instanceof DiscountType ? $type : '';
        $page   = max(1, (int) $this->request->getGet('page'));

        $perPage = config(DiscountsConfig::class)->perPage;
        $result  = model(DiscountModel::class, false)->search(['q' => $q, 'status' => $status, 'type' => $type], $page, $perPage);

        $data = [
            'discounts' => $result['discounts'],
            'total'     => $result['total'],
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $perPage)),
            'q'         => $q,
            'status'    => $status,
            'type'      => $type,
        ];

        return view($this->wantsFragment() ? 'IgniterShop\Discounts\Views\Admin\_table' : 'IgniterShop\Discounts\Views\Admin\index', $data);
    }

    public function new(): string
    {
        return $this->form(null, [
            'code'                     => '',
            'type'                     => DiscountType::Percentage->value,
            'percent'                  => '',
            'amount'                   => '',
            'scope'                    => DiscountScope::Order->value,
            'category_ids'             => [],
            'product_ids'              => [],
            'min_goods'                => '',
            'starts_at'                => '',
            'ends_at'                  => '',
            'usage_limit'              => '',
            'usage_limit_per_customer' => '',
            'first_order_only'         => '0',
            'logged_in_only'           => '0',
            'is_active'                => '1',
            'names'                    => array_fill_keys($this->locales(), ''),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        $form   = $this->posted();
        $errors = $this->validateForm($form);

        if ($errors !== []) {
            return $this->form(null, $form, $errors);
        }

        try {
            $id = (new DiscountAdmin())->create($this->row($form), $form['names'], $this->targetIds($form));
        } catch (DiscountValidationException $e) {
            return $this->form(null, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-discount-edit', $id))->with('message', lang('Discounts.admin.created'));
    }

    public function edit(int $id): string
    {
        $discount = $this->findDiscount($id);
        $targets  = (new DiscountAdmin())->targets($discount->id);
        $type     = $discount->type();

        return $this->form($discount, [
            'code'                     => (string) $discount->code,
            'type'                     => $type->value,
            'percent'                  => $type === DiscountType::Percentage ? DiscountMath::basisPointsToPercent($discount->value) : '',
            'amount'                   => $type === DiscountType::FixedAmount ? Money::toEuros($discount->value) : '',
            'scope'                    => $discount->scope()->value,
            'category_ids'             => array_map(strval(...), $targets['categories']),
            'product_ids'              => array_map(strval(...), $targets['products']),
            'min_goods'                => $discount->min_goods_gross !== null ? Money::toEuros($discount->min_goods_gross) : '',
            'starts_at'                => $discount->starts_at instanceof Time ? $discount->starts_at->format(self::DATETIME_INPUT) : '',
            'ends_at'                  => $discount->ends_at instanceof Time ? $discount->ends_at->format(self::DATETIME_INPUT) : '',
            'usage_limit'              => $discount->usage_limit !== null ? (string) $discount->usage_limit : '',
            'usage_limit_per_customer' => $discount->usage_limit_per_customer !== null ? (string) $discount->usage_limit_per_customer : '',
            'first_order_only'         => $discount->first_order_only ? '1' : '0',
            'logged_in_only'           => $discount->logged_in_only ? '1' : '0',
            'is_active'                => $discount->is_active ? '1' : '0',
            'names'                    => $this->nameValues($discount),
        ]);
    }

    public function update(int $id): RedirectResponse|string
    {
        $discount = $this->findDiscount($id);
        $form     = $this->posted();
        $errors   = $this->validateForm($form);

        if ($errors !== []) {
            return $this->form($discount, $form, $errors);
        }

        try {
            (new DiscountAdmin())->update($discount, $this->row($form), $form['names'], $this->targetIds($form));
        } catch (DiscountValidationException $e) {
            return $this->form($discount, $form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-discount-edit', $id))->with('message', lang('Discounts.admin.updated'));
    }

    /**
     * The submitted form as trimmed strings; names as locale => name,
     * targets as lists of id strings.
     *
     * @return array<string, mixed>
     */
    private function posted(): array
    {
        $form = [];

        foreach (['code', 'type', 'percent', 'amount', 'scope', 'min_goods', 'starts_at', 'ends_at', 'usage_limit', 'usage_limit_per_customer'] as $field) {
            $value        = $this->request->getPost($field);
            $form[$field] = is_string($value) ? trim($value) : '';
        }

        foreach (['first_order_only', 'logged_in_only', 'is_active'] as $flag) {
            $form[$flag] = $this->request->getPost($flag) === '1' ? '1' : '0';
        }

        foreach (['category_ids', 'product_ids'] as $list) {
            $value       = $this->request->getPost($list);
            $form[$list] = is_array($value) ? array_values(array_filter($value, static fn ($id): bool => is_string($id) && ctype_digit($id))) : [];
        }

        $posted = $this->request->getPost('names');
        $names  = [];

        foreach ($this->locales() as $locale) {
            $value          = is_array($posted) ? ($posted[$locale] ?? '') : '';
            $names[$locale] = is_string($value) ? trim($value) : '';
        }

        $form['names'] = $names;

        return $form;
    }

    /**
     * @param array<string, mixed> $form
     *
     * @return array<string, string> field => message
     */
    private function validateForm(array $form): array
    {
        $rules = [
            'code'                     => ['label' => 'Discounts.admin.fields.code', 'rules' => 'permit_empty|max_length[64]|regex_match[/\A[A-Za-z0-9_-]+\z/]', 'errors' => ['regex_match' => 'Discounts.admin.validation.code']],
            'type'                     => ['label' => 'Discounts.admin.fields.type', 'rules' => 'required|in_list[percentage,fixed_amount,free_shipping]'],
            'scope'                    => ['label' => 'Discounts.admin.fields.scope', 'rules' => 'required|in_list[order,categories,products]'],
            'min_goods'                => ['label' => 'Discounts.admin.fields.min_goods', 'rules' => 'permit_empty|euros'],
            'starts_at'                => ['label' => 'Discounts.admin.fields.starts_at', 'rules' => 'permit_empty|valid_date[' . self::DATETIME_INPUT . ']'],
            'ends_at'                  => ['label' => 'Discounts.admin.fields.ends_at', 'rules' => 'permit_empty|valid_date[' . self::DATETIME_INPUT . ']'],
            'usage_limit'              => ['label' => 'Discounts.admin.fields.usage_limit', 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000000000]'],
            'usage_limit_per_customer' => ['label' => 'Discounts.admin.fields.usage_limit_per_customer', 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[1000000000]'],
        ];

        foreach ($this->locales() as $locale) {
            $rules['names.' . $locale] = [
                'label' => lang('Discounts.admin.fields.name') . ' (' . strtoupper($locale) . ')',
                'rules' => ($locale === $this->defaultLocale() ? 'required' : 'permit_empty') . '|max_length[100]',
            ];
        }

        $errors = $this->validateData($form, $rules) ? [] : $this->validator->getErrors();

        if (! isset($errors['type'])) {
            if ($form['type'] === DiscountType::Percentage->value && DiscountMath::percentToBasisPoints($form['percent']) === null) {
                $errors['percent'] = lang('Discounts.admin.validation.percent');
            }

            if ($form['type'] === DiscountType::FixedAmount->value && (! Money::isValidEuros($form['amount']) || Money::toCents($form['amount']) < 1)) {
                $errors['amount'] = lang('Discounts.admin.validation.amount');
            }
        }

        if (! isset($errors['starts_at']) && ! isset($errors['ends_at']) && $form['starts_at'] !== '' && $form['ends_at'] !== '' && $form['ends_at'] <= $form['starts_at']) {
            $errors['ends_at'] = lang('Discounts.admin.validation.dates');
        }

        return $errors;
    }

    /**
     * Validated form values to a discount row.
     *
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function row(array $form): array
    {
        $type = DiscountType::from($form['type']);

        return [
            'code'  => $form['code'],
            'type'  => $type->value,
            'value' => match ($type) {
                DiscountType::Percentage   => (int) DiscountMath::percentToBasisPoints($form['percent']),
                DiscountType::FixedAmount  => Money::toCents($form['amount']),
                DiscountType::FreeShipping => 0,
            },
            'scope'                    => $form['scope'],
            'min_goods_gross'          => $form['min_goods'] === '' ? null : Money::toCents($form['min_goods']),
            'starts_at'                => self::dateTime($form['starts_at']),
            'ends_at'                  => self::dateTime($form['ends_at']),
            'usage_limit'              => $form['usage_limit'] === '' ? null : (int) $form['usage_limit'],
            'usage_limit_per_customer' => $form['usage_limit_per_customer'] === '' ? null : (int) $form['usage_limit_per_customer'],
            'first_order_only'         => (int) $form['first_order_only'],
            'logged_in_only'           => (int) $form['logged_in_only'],
            'is_active'                => (int) $form['is_active'],
        ];
    }

    /**
     * @param array<string, mixed> $form
     *
     * @return array{categories: list<int>, products: list<int>}
     */
    private function targetIds(array $form): array
    {
        return [
            'categories' => array_map(intval(...), $form['category_ids']),
            'products'   => array_map(intval(...), $form['product_ids']),
        ];
    }

    private static function dateTime(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return Time::createFromFormat(self::DATETIME_INPUT, $value)->format('Y-m-d H:i:00');
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(?Discount $discount, array $form, array $errors = []): string
    {
        $admin = new DiscountAdmin();
        $usage = new DiscountUsage();

        return view('IgniterShop\Discounts\Views\Admin\form', [
            'discount'   => $discount,
            'title'      => $discount?->name() ?? lang('Discounts.admin.new'),
            'form'       => $form,
            'errors'     => $errors,
            'locales'    => $this->locales(),
            'categories' => $admin->categoryRows(),
            'products'   => $admin->productOptions(),
            'stats'      => $discount instanceof Discount ? $usage->stats($discount->id) : null,
            'recent'     => $discount instanceof Discount ? $usage->recent($discount->id) : [],
            'action'     => $discount instanceof Discount ? url_to('admin-discount-update', $discount->id) : url_to('admin-discount-create'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function nameValues(Discount $discount): array
    {
        /** @var array<string, object> $translations */
        $translations = $discount->translations ?? [];
        $values       = [];

        foreach ($this->locales() as $locale) {
            $values[$locale] = (string) ($translations[$locale]->name ?? '');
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

    private function findDiscount(int $id): Discount
    {
        $discount = model(DiscountModel::class, false)->withAllTranslations()->find($id);

        if (! $discount instanceof Discount) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $discount;
    }
}
