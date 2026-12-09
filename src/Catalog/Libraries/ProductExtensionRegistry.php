<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Catalog\Config\Catalog as CatalogConfig;
use IgniterShop\Catalog\Contracts\ProductExtensionInterface;
use IgniterShop\Core\Libraries\OrderedList;
use UnexpectedValueException;

/**
 * The registered product extensions (`Catalog::$productExtensions`), by
 * key, sorted by their `order`. What `service('productExtensions')`
 * returns; the product form, the duplicator, the catalog export and import
 * and the storefront go through it, so none of them names an extension.
 */
class ProductExtensionRegistry
{
    /**
     * @var array<string, ProductExtensionInterface> in display order
     */
    private array $extensions = [];

    public function __construct(?CatalogConfig $config = null)
    {
        $config ??= config(CatalogConfig::class);

        foreach (OrderedList::classes($config->productExtensions) as $class) {
            $extension = class_exists($class) ? new $class() : null;

            if (! $extension instanceof ProductExtensionInterface) {
                throw new UnexpectedValueException(sprintf('Catalog::$productExtensions: %s must be a class implementing %s.', $class, ProductExtensionInterface::class));
            }

            $key = $extension->key();

            if (preg_match('/\A[a-z0-9_]{1,30}\z/', $key) !== 1) {
                throw new UnexpectedValueException(sprintf('Catalog::$productExtensions: the key "%s" of %s must be 1–30 characters a-z, 0-9 or _.', $key, $class));
            }

            if (isset($this->extensions[$key])) {
                throw new UnexpectedValueException(sprintf('Catalog::$productExtensions: the key "%s" of %s is taken by %s.', $key, $class, $this->extensions[$key]::class));
            }

            $this->extensions[$key] = $extension;
        }
    }

    /**
     * @return array<string, ProductExtensionInterface>
     */
    public function all(): array
    {
        return $this->extensions;
    }

    public function get(string $key): ?ProductExtensionInterface
    {
        return $this->extensions[$key] ?? null;
    }

    /**
     * The validation rules of every extension's form fields.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->extensions as $extension) {
            $rules += $extension->rules();
        }

        return $rules;
    }

    /**
     * The stored values of every extension's form fields.
     *
     * @return array<string, string>
     */
    public function formValues(int $productId): array
    {
        $values = [];

        foreach ($this->extensions as $extension) {
            $values += $extension->formValues($productId);
        }

        return $values;
    }

    /**
     * The HTML of every extension's form fields, one after another.
     *
     * @param array<string, mixed>  $values
     * @param array<string, string> $errors
     */
    public function formFields(array $values, array $errors): string
    {
        $html = '';

        foreach ($this->extensions as $extension) {
            $html .= $extension->formFields($values, $errors);
        }

        return $html;
    }

    /**
     * Whether one of the errors belongs to an extension's field, so the
     * form opens its "Advanced" block.
     *
     * @param array<string, string> $errors
     */
    public function hasErrors(array $errors): bool
    {
        return array_intersect_key($errors, $this->rules()) !== [];
    }

    /**
     * Hands each extension the posted values of its own fields.
     *
     * @param array<string, mixed> $input the whole posted form
     */
    public function save(int $productId, array $input): void
    {
        foreach ($this->extensions as $extension) {
            $extension->save($productId, array_intersect_key($input, $extension->rules()));
        }
    }

    public function duplicate(int $sourceId, int $copyId): void
    {
        foreach ($this->extensions as $extension) {
            $extension->duplicate($sourceId, $copyId);
        }
    }

    /**
     * Every extension's data of a product, by key; empty ones left out.
     *
     * @return array<string, array<string, mixed>>
     */
    public function export(int $productId): array
    {
        $data = [];

        foreach ($this->extensions as $key => $extension) {
            $values = $extension->export($productId);

            if ($values !== []) {
                $data[$key] = $values;
            }
        }

        return $data;
    }

    /**
     * Hands each extension its part of a product's `extensions` entry; a
     * key no extension knows is reported, not imported.
     *
     * @param array<array-key, mixed> $data the product's `extensions`
     *
     * @return list<string> what was skipped, line by line
     */
    public function import(int $productId, array $data): array
    {
        $log = [];

        foreach ($data as $key => $values) {
            $extension = $this->extensions[(string) $key] ?? null;

            if ($extension === null) {
                $log[] = sprintf('extensions.%s: no product extension of that key, skipped', $key);

                continue;
            }

            if (! is_array($values)) {
                $log[] = sprintf('extensions.%s: not an object, skipped', $key);

                continue;
            }

            /** @var array<string, mixed> $values */
            $extension->import($productId, $values);
        }

        return $log;
    }

    /**
     * Every extension's storefront values of a product, by key.
     *
     * @return array<string, array<string, bool|float|int|string|null>>
     */
    public function storefrontValues(int $productId): array
    {
        $values = [];

        foreach ($this->extensions as $key => $extension) {
            $values[$key] = $extension->storefrontValues($productId);
        }

        return $values;
    }
}
