<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Contracts;

/**
 * Attributes another domain or an add-on adds to every product (whether it
 * can be gift-wrapped, a care label, …), stored where the extension
 * decides: its own table or its own columns. The Catalog never names them;
 * it asks every registered extension, through
 * `service('productExtensions')` (Libraries\ProductExtensionRegistry), to
 * take part in:
 *
 * - the admin product form: fields in its collapsed "Advanced" block, their
 *   validation and saving, in the same transaction as the product;
 * - the product duplicator, catalog:export and catalog:import, the data
 *   under `extensions.<key>` of each product in the catalog JSON;
 * - the storefront: read-only values the product page and its slots read
 *   (`shop.product.*`, see docs/slots.md).
 *
 * Register a class in Config\Catalog::$productExtensions from the owning
 * domain's or package's Config/Registrar.php (a list, so it is appended;
 * an entry may be `['class' => …, 'order' => 10]`, lower first). It is
 * created without constructor arguments.
 */
interface ProductExtensionInterface
{
    /**
     * Its name in the catalog JSON and in the storefront values, unique,
     * 1–30 characters a-z, 0-9 or _ (e.g. `gift_wrap`).
     */
    public function key(): string;

    /**
     * The fields it adds to the admin product form, as CI4 validation
     * rules by field name. Name the fields so they cannot clash with the
     * product's own (`status`, `tax_class_id`, `translations`, …); prefixing
     * them with the key is safest. A checkbox needs `permit_empty`, as an
     * unchecked one is not posted.
     *
     * @return array<string, array{label: string, rules: string}>
     */
    public function rules(): array;

    /**
     * The stored values of its fields, for the admin form of a product.
     *
     * @return array<string, string>
     */
    public function formValues(int $productId): array;

    /**
     * The HTML of its fields, rendered in the form's "Advanced" block.
     * $values are the stored values, or the posted ones after a failed
     * validation; $errors are the form's errors by field name. Escape
     * everything; no inline scripts.
     *
     * @param array<string, mixed>  $values
     * @param array<string, string> $errors
     */
    public function formFields(array $values, array $errors): string;

    /**
     * Saves its fields after the form validated, inside the product's
     * transaction. $input holds the posted values of the fields of rules();
     * a field that was not posted (an unchecked checkbox) is missing.
     *
     * @param array<string, mixed> $input
     */
    public function save(int $productId, array $input): void;

    /**
     * Copies its data to a copy of the product (ProductDuplicator), inside
     * the duplicator's transaction.
     */
    public function duplicate(int $sourceId, int $copyId): void;

    /**
     * Its data of a product for catalog:export, written under
     * `extensions.<key>`; an empty array leaves it out.
     *
     * @return array<string, mixed>
     */
    public function export(int $productId): array;

    /**
     * Brings its data back from catalog:import, when the product's entry
     * has `extensions.<key>`. A value the data does not give should keep
     * the stored one.
     *
     * @param array<string, mixed> $data
     */
    public function import(int $productId, array $data): void;

    /**
     * Read-only values the storefront needs for the product page, e.g.
     * `['wrappable' => true]`. One value has a meaning for the platform:
     * `personalizable` (bool) says that pieces of the product can be made
     * to the customer's specifications, so the page says those cannot be
     * returned without a reason.
     *
     * @return array<string, bool|float|int|string|null>
     */
    public function storefrontValues(int $productId): array;
}
