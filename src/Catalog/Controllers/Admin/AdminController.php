<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use Closure;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use IgniterShop\Catalog\Entities\Category;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Models\CategoryModel;
use IgniterShop\Catalog\Models\OptionModel;
use IgniterShop\Catalog\Models\OptionValueModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Languages\Services\ShopLanguages;

/**
 * Shared plumbing of the catalog admin screens.
 *
 * Forms are re-rendered with the submitted values and the errors when
 * validation fails (no redirect), so a view only ever reads `$form` and
 * `$errors` and never needs old input from the session.
 */
abstract class AdminController extends BaseController
{
    /**
     * The shop's enabled languages, the default one first (Settings ›
     * Languages). A language switched off keeps its texts but is not offered.
     *
     * @return list<string>
     */
    protected function locales(): array
    {
        return (new ShopLanguages())->enabled();
    }

    protected function defaultLocale(): string
    {
        return config('App')->defaultLocale;
    }

    /**
     * A translated field of an entity in the admin's locale, falling back
     * to the default locale and then to any locale that has it.
     */
    protected function translated(object $entity, string $field = 'name'): string
    {
        /** @var array<string, object> $translations */
        $translations = $entity->translations ?? [];
        $order        = [$this->request->getLocale(), $this->defaultLocale(), ...array_keys($translations)];

        foreach ($order as $locale) {
            $value = $translations[$locale]->{$field} ?? null;

            if ($value !== null && (string) $value !== '') {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * Translations of an entity as form values: locale => field => value.
     *
     * @param list<string> $fields
     *
     * @return array<string, array<string, string>>
     */
    protected function translationValues(?object $entity, array $fields): array
    {
        /** @var array<string, object> $translations */
        $translations = $entity->translations ?? [];
        $values       = [];

        foreach ($this->locales() as $locale) {
            foreach ($fields as $field) {
                $values[$locale][$field] = (string) ($translations[$locale]->{$field} ?? '');
            }
        }

        return $values;
    }

    /**
     * Validation rules for translated fields. The default locale needs a
     * name; another locale needs one only when any of its fields is filled,
     * so an untranslated locale can stay empty.
     *
     * @param array<string, string> $fieldRules field => rules without required/permit_empty
     *
     * @return array<string, array{label: string, rules: string}>
     */
    protected function translationRules(array $fieldRules): array
    {
        /** @var array<string, array<string, mixed>> $posted */
        $posted = (array) $this->request->getPost('translations');
        $rules  = [];

        foreach ($this->locales() as $locale) {
            $filled = false;

            foreach (array_keys($fieldRules) as $field) {
                if (trim((string) ($posted[$locale][$field] ?? '')) !== '') {
                    $filled = true;
                }
            }

            foreach ($fieldRules as $field => $fieldRule) {
                $required = $field === 'name' && ($locale === $this->defaultLocale() || $filled);

                $rules['translations.' . $locale . '.' . $field] = [
                    'label' => lang('Catalog.fields.' . $field) . ' (' . strtoupper($locale) . ')',
                    'rules' => ($required ? 'required|' : 'permit_empty|') . $fieldRule,
                ];
            }
        }

        return $rules;
    }

    /**
     * The submitted translations with every field trimmed, limited to the
     * given fields and to locales that have a name.
     *
     * @param list<string> $fields
     *
     * @return array<string, array<string, string|null>>
     */
    protected function postedTranslations(array $fields): array
    {
        /** @var array<string, array<string, mixed>> $posted */
        $posted       = (array) $this->request->getPost('translations');
        $translations = [];

        foreach ($this->locales() as $locale) {
            $name = trim((string) ($posted[$locale]['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            foreach ($fields as $field) {
                $value = trim((string) ($posted[$locale][$field] ?? ''));

                $translations[$locale][$field] = $value === '' && $field !== 'name' && $field !== 'slug' ? null : $value;
            }
        }

        return $translations;
    }

    /**
     * Locales the admin took away in the language tabs
     * (`translations_removed[]`): supported, never the default one, and not
     * among the locales still submitted.
     *
     * @param array<string, mixed> $kept the submitted translations, locale => fields
     *
     * @return list<string>
     */
    protected function removedLocales(array $kept): array
    {
        $posted  = (array) $this->request->getPost('translations_removed');
        $removed = [];

        foreach ($this->locales() as $locale) {
            if ($locale !== $this->defaultLocale() && ! isset($kept[$locale]) && in_array($locale, $posted, true)) {
                $removed[] = $locale;
            }
        }

        return $removed;
    }

    /**
     * Errors a service refused one locale with, keyed like the form fields.
     *
     * @param array<string, string> $errors
     *
     * @return array<string, string>
     */
    protected function prefixErrors(array $errors, string $prefix): array
    {
        $prefixed = [];

        foreach ($errors as $field => $message) {
            $prefixed[$prefix . $field] = $message;
        }

        return $prefixed;
    }

    /**
     * Errors a service refused the default locale with, keyed like the form
     * fields: translated fields go under translations.<default>.
     *
     * @param array<string, string> $errors
     * @param list<string>          $translatedFields
     *
     * @return array<string, string>
     */
    protected function localeErrors(array $errors, array $translatedFields): array
    {
        $mapped = [];

        foreach ($errors as $field => $message) {
            $key          = in_array($field, $translatedFields, true) ? 'translations.' . $this->defaultLocale() . '.' . $field : $field;
            $mapped[$key] = $message;
        }

        return $mapped;
    }

    /**
     * Saves every locale except the default one, with errors keyed like the
     * form fields.
     *
     * @param array<string, array<string, string|null>>         $translations
     * @param Closure(string, array<string, string|null>): void $save
     *
     * @throws CatalogValidationException
     */
    protected function saveOtherLocales(array $translations, Closure $save): void
    {
        foreach ($translations as $locale => $fields) {
            if ($locale === $this->defaultLocale()) {
                continue;
            }

            try {
                $save($locale, $fields);
            } catch (CatalogValidationException $e) {
                throw CatalogValidationException::withErrors($this->prefixErrors($e->getErrors(), 'translations.' . $locale . '.'));
            }
        }
    }

    /**
     * A submitted value, trimmed. Nested fields use dots: "variant.sku".
     */
    protected function postString(string $key): string
    {
        $value = $this->request->getPost(self::bracketed($key));

        return is_scalar($value) ? trim((string) $value) : '';
    }

    protected function postFlag(string $key): int
    {
        return $this->postString($key) === '1' ? 1 : 0;
    }

    protected function postIntOrNull(string $key): ?int
    {
        $value = $this->postString($key);

        return $value === '' ? null : (int) $value;
    }

    protected function formatPrice(?int $cents): string
    {
        if ($cents === null) {
            return '';
        }

        helper('money');

        return format_money($cents);
    }

    /**
     * The option values of each variant as a label, e.g. "Size: M, Colour: Red".
     *
     * @param list<int> $variantIds
     *
     * @return array<int, string>
     */
    protected function variantOptionLabels(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = Database::connect()->table('variant_option_values')
            ->select('variant_option_values.variant_id, option_values.option_id, option_values.id AS value_id')
            ->join('option_values', 'option_values.id = variant_option_values.option_value_id')
            ->join('options', 'options.id = option_values.option_id')
            ->whereIn('variant_option_values.variant_id', $variantIds)
            ->orderBy('options.position', 'ASC')
            ->orderBy('options.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $optionNames = [];

        foreach (model(OptionModel::class, false)->withAllTranslations()->findAll() as $option) {
            $optionNames[(int) $option->id] = $this->translated($option);
        }

        $valueNames = [];

        foreach (model(OptionValueModel::class, false)->withAllTranslations()->whereIn('id', array_column($rows, 'value_id'))->findAll() as $value) {
            $valueNames[(int) $value->id] = $this->translated($value);
        }

        $labels = [];

        foreach ($rows as $row) {
            $labels[(int) $row['variant_id']][] = ($optionNames[(int) $row['option_id']] ?? '') . ': ' . ($valueNames[(int) $row['value_id']] ?? '');
        }

        return array_map(static fn (array $parts): string => implode(', ', $parts), $labels);
    }

    /**
     * The category tree flattened for a select or a table, depth first.
     *
     * @param int|null $excludeId leave out this category and everything below it
     *
     * @return list<array{category: Category, depth: int, name: string, path: list<string>}>
     */
    protected function flatCategories(?int $excludeId = null): array
    {
        $tree = model(CategoryModel::class, false)->withAllTranslations()->tree(false);
        $rows = [];

        $walk = function (array $nodes, int $depth, array $path) use (&$walk, &$rows, $excludeId): void {
            foreach ($nodes as $node) {
                /** @var Category $category */
                $category = $node['category'];

                if ($category->id === $excludeId) {
                    continue;
                }

                $name   = $this->translated($category);
                $rows[] = ['category' => $category, 'depth' => $depth, 'name' => $name, 'path' => [...$path, $name]];
                $walk($node['children'], $depth + 1, [...$path, $name]);
            }
        };
        $walk($tree, 0, []);

        return $rows;
    }

    /**
     * Categories as select options with their whole path ("Clothing ›
     * Shirts"), so a name that appears twice is still clear.
     *
     * @return array<int, string>
     */
    protected function categoryOptions(?int $excludeId = null): array
    {
        $options = [];

        foreach ($this->flatCategories($excludeId) as $row) {
            $options[(int) $row['category']->id] = implode(' › ', $row['path']);
        }

        return $options;
    }

    /**
     * A product image as the admin shows it: the smallest rendition, its
     * alt text and variant.
     *
     * @return array{id: int, url: string, large: string, width: int, height: int, alt: string, kind: string, variantId: string, position: int}
     */
    protected function imageRow(ProductImage $image): array
    {
        $renditions = new ImageRenditions();
        $widths     = $renditions->widths($image->width);
        $width      = $widths[0] ?? 0;
        $largest    = $widths === [] ? 0 : max($widths);

        return [
            'id'        => (int) $image->id,
            'url'       => $width > 0 ? $renditions->url($image->path, $width, ImageRenditions::JPEG) : '',
            'large'     => $largest > 0 ? $renditions->url($image->path, $largest, ImageRenditions::JPEG) : '',
            'width'     => $width,
            'height'    => ImageRenditions::heightFor($width, $image->width, $image->height),
            'alt'       => (string) $image->alt,
            'kind'      => $image->kind,
            'variantId' => (string) ($image->variant_id ?? ''),
            'position'  => $image->position,
        ];
    }

    /**
     * The variants an image can show, labelled by SKU and options:
     * variant id => "SKU (Size: M)".
     *
     * @return array<int, string>
     */
    protected function variantChoices(int $productId): array
    {
        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)->where('product_id', $productId)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
        $labels   = $this->variantOptionLabels(array_map(static fn (ProductVariant $variant): int => (int) $variant->id, $variants));
        $choices  = [];

        foreach ($variants as $variant) {
            $options                     = $labels[(int) $variant->id] ?? '';
            $choices[(int) $variant->id] = $options === '' ? $variant->sku : $variant->sku . ' (' . $options . ')';
        }

        return $choices;
    }

    protected function success(string $route, string $message, int|string ...$params): RedirectResponse
    {
        return redirect()->to(url_to($route, ...$params))->with('message', $message);
    }

    protected function failure(string $route, string $message, int|string ...$params): RedirectResponse
    {
        return redirect()->to(url_to($route, ...$params))->with('error', $message);
    }

    /**
     * "variant.sku" => "variant[sku]", the syntax IncomingRequest reads.
     */
    private static function bracketed(string $key): string
    {
        $parts = explode('.', $key);
        $first = array_shift($parts);

        return $first . implode('', array_map(static fn (string $part): string => '[' . $part . ']', $parts));
    }
}
