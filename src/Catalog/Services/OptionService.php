<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\OptionModel;
use IgniterShop\Catalog\Models\OptionTranslationModel;
use IgniterShop\Catalog\Models\OptionValueModel;
use IgniterShop\Catalog\Models\OptionValueTranslationModel;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Writes options (Size, Colour) and their values (M, Red), each with a name
 * per locale. Options and values have no slug.
 *
 * Deleting is refused while something still depends on the row: an option
 * with values, or a value a variant is made of.
 *
 * @internal
 */
final readonly class OptionService
{
    use RunsInTransaction;

    private OptionModel $options;
    private OptionTranslationModel $optionTranslations;
    private OptionValueModel $values;
    private OptionValueTranslationModel $valueTranslations;
    private TranslationWriter $writer;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct()
    {
        $this->options            = model(OptionModel::class, false);
        $this->optionTranslations = model(OptionTranslationModel::class, false);
        $this->values             = model(OptionValueModel::class, false);
        $this->valueTranslations  = model(OptionValueTranslationModel::class, false);
        $this->writer             = new TranslationWriter();
        $this->db                 = Database::connect();
    }

    /**
     * @param array{code: string, position?: int} $option
     * @param array<string, array{name: string}>  $names  locale => name
     *
     * @return int the option id
     *
     * @throws CatalogValidationException
     */
    public function createOption(array $option, array $names): int
    {
        $this->requireDefaultLocale($names);

        return $this->transaction($this->db, function () use ($option, $names): int {
            $optionId = $this->options->insert(['code' => $option['code'], 'position' => $option['position'] ?? 0]);

            if ($optionId === false) {
                throw CatalogValidationException::withErrors($this->options->errors());
            }

            $this->saveNames($this->optionTranslations, 'option_id', (int) $optionId, $names);

            return (int) $optionId;
        });
    }

    /**
     * @param array{code: string, position?: int} $option
     * @param array<string, array{name: string}>  $names   locale => name
     * @param list<string>                        $removed locales whose name is taken away
     *
     * @throws CatalogValidationException
     */
    public function updateOption(int $optionId, array $option, array $names, array $removed = []): void
    {
        $this->transaction($this->db, function () use ($optionId, $option, $names, $removed): void {
            if (! $this->options->update($optionId, ['id' => $optionId, 'code' => $option['code'], 'position' => $option['position'] ?? 0])) {
                throw CatalogValidationException::withErrors($this->options->errors());
            }

            $this->saveNames($this->optionTranslations, 'option_id', $optionId, $names);
            $this->removeNames($this->optionTranslations, 'option_id', $optionId, $removed);
        });
    }

    /**
     * @throws CatalogValidationException when the option still has values
     */
    public function deleteOption(int $optionId): void
    {
        if ($this->values->where('option_id', $optionId)->countAllResults() > 0) {
            throw CatalogValidationException::withErrors(['option' => lang('Catalog.admin.options.hasValues')]);
        }

        $this->options->delete($optionId);
    }

    /**
     * @param array{code: string, position?: int, swatch?: string|null} $value
     * @param array<string, array{name: string}>                        $names locale => name
     *
     * @return int the value id
     *
     * @throws CatalogValidationException
     */
    public function createValue(int $optionId, array $value, array $names): int
    {
        $this->requireDefaultLocale($names);
        $this->requireFreeValueCode($optionId, $value['code'], null);

        return $this->transaction($this->db, function () use ($optionId, $value, $names): int {
            $valueId = $this->values->insert([
                'option_id' => $optionId,
                'code'      => $value['code'],
                'swatch'    => $value['swatch'] ?? null,
                'position'  => $value['position'] ?? 0,
            ]);

            if ($valueId === false) {
                throw CatalogValidationException::withErrors($this->values->errors());
            }

            $this->saveNames($this->valueTranslations, 'option_value_id', (int) $valueId, $names);

            return (int) $valueId;
        });
    }

    /**
     * @param array{code: string, position?: int, swatch?: string|null} $value
     * @param array<string, array{name: string}>                        $names   locale => name
     * @param list<string>                                              $removed locales whose name is taken away
     *
     * @throws CatalogValidationException
     */
    public function updateValue(int $valueId, array $value, array $names, array $removed = []): void
    {
        $optionId = (int) $this->values->find($valueId)?->option_id;
        $this->requireFreeValueCode($optionId, $value['code'], $valueId);

        $this->transaction($this->db, function () use ($valueId, $value, $names, $removed): void {
            if (! $this->values->update($valueId, ['code' => $value['code'], 'swatch' => $value['swatch'] ?? null, 'position' => $value['position'] ?? 0])) {
                throw CatalogValidationException::withErrors($this->values->errors());
            }

            $this->saveNames($this->valueTranslations, 'option_value_id', $valueId, $names);
            $this->removeNames($this->valueTranslations, 'option_value_id', $valueId, $removed);
        });
    }

    /**
     * @throws CatalogValidationException when a variant is made of the value
     */
    public function deleteValue(int $valueId): void
    {
        if ($this->db->table('variant_option_values')->where('option_value_id', $valueId)->countAllResults() > 0) {
            throw CatalogValidationException::withErrors(['value' => lang('Catalog.admin.optionValues.inUse')]);
        }

        $this->values->delete($valueId);
    }

    /**
     * @param array<string, array{name: string}> $names
     */
    private function saveNames(OptionTranslationModel|OptionValueTranslationModel $model, string $ownerKey, int $ownerId, array $names): void
    {
        foreach ($names as $locale => $fields) {
            try {
                $this->writer->save($model, $ownerKey, $ownerId, (string) $locale, ['name' => $fields['name']], false);
            } catch (CatalogValidationException $e) {
                $errors = [];

                foreach ($e->getErrors() as $field => $message) {
                    $errors['translations.' . $locale . '.' . $field] = $message;
                }

                throw CatalogValidationException::withErrors($errors);
            }
        }
    }

    /**
     * @param list<string> $locales
     */
    private function removeNames(OptionTranslationModel|OptionValueTranslationModel $model, string $ownerKey, int $ownerId, array $locales): void
    {
        foreach ($locales as $locale) {
            $this->writer->delete($model, $ownerKey, $ownerId, $locale);
        }
    }

    /**
     * @param array<string, array{name: string}> $names
     */
    private function requireDefaultLocale(array $names): void
    {
        $defaultLocale = config('App')->defaultLocale;

        if (! isset($names[$defaultLocale])) {
            throw CatalogValidationException::withErrors([
                'translations' => lang('Catalog.validation.defaultLocaleRequired', [$defaultLocale]),
            ]);
        }
    }

    private function requireFreeValueCode(int $optionId, string $code, ?int $exceptId): void
    {
        $query = $this->values->builder()->where('option_id', $optionId)->where('code', $code);

        if ($exceptId !== null) {
            $query->where('id !=', $exceptId);
        }

        if ($query->countAllResults() > 0) {
            throw CatalogValidationException::withErrors(['code' => lang('Catalog.admin.optionValues.codeTaken')]);
        }
    }
}
