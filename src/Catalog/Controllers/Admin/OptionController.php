<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use IgniterShop\Catalog\Entities\Option;
use IgniterShop\Catalog\Entities\OptionValue;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\OptionModel;
use IgniterShop\Catalog\Models\OptionValueModel;
use IgniterShop\Catalog\Services\OptionService;

/**
 * Options a product varies by (Size, Colour) and their values (M, Red).
 */
class OptionController extends AdminController
{
    public function index(): string
    {
        /** @var list<Option> $options */
        $options = model(OptionModel::class, false)->withAllTranslations()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
        $counts  = $this->valueCounts();

        $rows = array_map(fn (Option $option): array => [
            'id'         => (int) $option->id,
            'code'       => $option->code,
            'name'       => $this->translated($option),
            'position'   => $option->position,
            'valueCount' => $counts[(int) $option->id] ?? 0,
        ], $options);

        return view('IgniterShop\Catalog\Views\Admin\options\index', ['rows' => $rows]);
    }

    public function new(): string
    {
        return $this->optionForm(null, [
            'code'         => '',
            'position'     => '0',
            'translations' => $this->translationValues(null, ['name']),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        if (! $this->validate($this->rules())) {
            return $this->optionForm(null, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $optionId = (new OptionService())->createOption($this->postedCode(), $this->postedNames());
        } catch (CatalogValidationException $e) {
            return $this->optionForm(null, $this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-option-edit', lang('Catalog.admin.options.created'), $optionId);
    }

    public function edit(int $optionId): string
    {
        $option = $this->findOption($optionId);

        return $this->optionForm($option, [
            'code'         => $option->code,
            'position'     => (string) $option->position,
            'translations' => $this->translationValues($option, ['name']),
        ]);
    }

    public function update(int $optionId): RedirectResponse|string
    {
        $option = $this->findOption($optionId);

        if (! $this->validate($this->rules('is_unique[options.code,id,' . $optionId . ']'))) {
            return $this->optionForm($option, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $names = $this->postedNames();
            (new OptionService())->updateOption($optionId, $this->postedCode(), $names, $this->removedLocales($names));
        } catch (CatalogValidationException $e) {
            return $this->optionForm($option, $this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-option-edit', lang('Catalog.admin.options.updated'), $optionId);
    }

    public function delete(int $optionId): RedirectResponse
    {
        $this->findOption($optionId);

        try {
            (new OptionService())->deleteOption($optionId);
        } catch (CatalogValidationException $e) {
            return $this->failure('admin-catalog-option-edit', implode(' ', $e->getErrors()), $optionId);
        }

        return $this->success('admin-catalog-options', lang('Catalog.admin.options.deleted'));
    }

    public function newValue(int $optionId): string
    {
        $option = $this->findOption($optionId);

        return $this->valueForm($option, null, [
            'code'         => '',
            'swatch'       => '',
            'position'     => '0',
            'translations' => $this->translationValues(null, ['name']),
        ]);
    }

    public function createValue(int $optionId): RedirectResponse|string
    {
        $option = $this->findOption($optionId);

        if (! $this->validate($this->valueRules())) {
            return $this->valueForm($option, null, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            (new OptionService())->createValue($optionId, $this->postedValue(), $this->postedNames());
        } catch (CatalogValidationException $e) {
            return $this->valueForm($option, null, $this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-option-edit', lang('Catalog.admin.optionValues.created'), $optionId);
    }

    public function editValue(int $optionId, int $valueId): string
    {
        $option = $this->findOption($optionId);
        $value  = $this->findValue($optionId, $valueId);

        return $this->valueForm($option, $value, [
            'code'         => $value->code,
            'swatch'       => (string) $value->swatch,
            'position'     => (string) $value->position,
            'translations' => $this->translationValues($value, ['name']),
        ]);
    }

    public function updateValue(int $optionId, int $valueId): RedirectResponse|string
    {
        $option = $this->findOption($optionId);
        $value  = $this->findValue($optionId, $valueId);

        if (! $this->validate($this->valueRules())) {
            return $this->valueForm($option, $value, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $names = $this->postedNames();
            (new OptionService())->updateValue($valueId, $this->postedValue(), $names, $this->removedLocales($names));
        } catch (CatalogValidationException $e) {
            return $this->valueForm($option, $value, $this->request->getPost(), $e->getErrors());
        }

        return $this->success('admin-catalog-option-edit', lang('Catalog.admin.optionValues.updated'), $optionId);
    }

    public function deleteValue(int $optionId, int $valueId): RedirectResponse
    {
        $this->findOption($optionId);
        $this->findValue($optionId, $valueId);

        try {
            (new OptionService())->deleteValue($valueId);
        } catch (CatalogValidationException $e) {
            return $this->failure('admin-catalog-option-edit', implode(' ', $e->getErrors()), $optionId);
        }

        return $this->success('admin-catalog-option-edit', lang('Catalog.admin.optionValues.deleted'), $optionId);
    }

    /**
     * @param string $unique the uniqueness rule for the code ('' for values,
     *                       whose code is unique per option and checked by
     *                       OptionService)
     *
     * @return array<string, array{label: string, rules: string}>
     */
    private function rules(string $unique = 'is_unique[options.code]'): array
    {
        return [
            'code'     => ['label' => lang('Catalog.fields.code'), 'rules' => 'required|max_length[64]|regex_match[/^[a-z0-9_-]+$/]' . ($unique === '' ? '' : '|' . $unique)],
            'position' => ['label' => lang('Catalog.fields.position'), 'rules' => 'permit_empty|integer'],
            ...$this->translationRules(['name' => 'max_length[191]']),
        ];
    }

    /**
     * Rules of an option value: those of an option plus the colour swatch.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    private function valueRules(): array
    {
        return [
            ...$this->rules(''),
            'swatch' => ['label' => lang('Catalog.fields.swatch'), 'rules' => 'permit_empty|regex_match[/^#[0-9a-fA-F]{6}$/]'],
        ];
    }

    /**
     * The posted value with its swatch, lower-cased; none unless "use a colour" is ticked.
     *
     * @return array{code: string, position: int, swatch: string|null}
     */
    private function postedValue(): array
    {
        $swatch = strtolower($this->postString('swatch'));

        return [...$this->postedCode(), 'swatch' => $swatch === '' || $this->postString('has_swatch') !== '1' ? null : $swatch];
    }

    /**
     * @return array{code: string, position: int}
     */
    private function postedCode(): array
    {
        return ['code' => $this->postString('code'), 'position' => (int) $this->postString('position')];
    }

    /**
     * @return array<string, array{name: string}>
     */
    private function postedNames(): array
    {
        $names = [];

        foreach ($this->postedTranslations(['name']) as $locale => $fields) {
            $names[$locale] = ['name' => (string) $fields['name']];
        }

        return $names;
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function optionForm(?Option $option, array $form, array $errors = []): string
    {
        $optionId = $option === null ? null : (int) $option->id;
        $values   = [];

        if ($optionId !== null) {
            /** @var list<OptionValue> $found */
            $found  = model(OptionValueModel::class, false)->withAllTranslations()->where('option_id', $optionId)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
            $values = array_map(fn (OptionValue $value): array => [
                'id'       => (int) $value->id,
                'code'     => $value->code,
                'name'     => $this->translated($value),
                'position' => $value->position,
            ], $found);
        }

        return view('IgniterShop\Catalog\Views\Admin\options\form', [
            'option'  => $option,
            'name'    => $option === null ? '' : $this->translated($option),
            'form'    => $form,
            'errors'  => $errors,
            'locales' => $this->locales(),
            'values'  => $values,
            'action'  => $optionId === null ? url_to('admin-catalog-option-create') : url_to('admin-catalog-option-update', $optionId),
        ]);
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function valueForm(Option $option, ?OptionValue $value, array $form, array $errors = []): string
    {
        $optionId = (int) $option->id;

        return view('IgniterShop\Catalog\Views\Admin\options\value_form', [
            'option'     => $option,
            'optionName' => $this->translated($option),
            'value'      => $value,
            'form'       => $form,
            'errors'     => $errors,
            'locales'    => $this->locales(),
            'action'     => $value === null
                ? url_to('admin-catalog-option-value-create', $optionId)
                : url_to('admin-catalog-option-value-update', $optionId, (int) $value->id),
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function valueCounts(): array
    {
        $rows = Database::connect()->table('option_values')
            ->select('option_id, COUNT(*) AS value_count')
            ->groupBy('option_id')
            ->get()
            ->getResultArray();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['option_id']] = (int) $row['value_count'];
        }

        return $counts;
    }

    private function findOption(int $optionId): Option
    {
        $option = model(OptionModel::class, false)->withAllTranslations()->find($optionId);

        if (! $option instanceof Option) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $option;
    }

    private function findValue(int $optionId, int $valueId): OptionValue
    {
        $value = model(OptionValueModel::class, false)->withAllTranslations()->where('option_id', $optionId)->find($valueId);

        if (! $value instanceof OptionValue) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $value;
    }
}
