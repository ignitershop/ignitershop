<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use IgniterShop\Catalog\Contracts\ProductExtensionInterface;

/**
 * A product extension like an add-on would register: one text field
 * (`fake_motto`), kept in memory instead of its own table.
 */
final class FakeProductExtension implements ProductExtensionInterface
{
    public const string KEY = 'fake';

    /**
     * Stored mottos, product id => motto.
     *
     * @var array<int, string>
     */
    public static array $mottos = [];

    /**
     * What save() was handed, last call.
     *
     * @var array<string, mixed>|null
     */
    public static ?array $saved = null;

    public static function reset(): void
    {
        self::$mottos = [];
        self::$saved  = null;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function rules(): array
    {
        return ['fake_motto' => ['label' => 'Motto', 'rules' => 'permit_empty|max_length[10]']];
    }

    public function formValues(int $productId): array
    {
        return ['fake_motto' => self::$mottos[$productId] ?? ''];
    }

    public function formFields(array $values, array $errors): string
    {
        $value = $values['fake_motto'] ?? '';

        return '<input name="fake_motto" value="' . esc(is_scalar($value) ? (string) $value : '', 'attr') . '" data-fake-extension>'
            . (isset($errors['fake_motto']) ? '<div data-fake-error>' . esc($errors['fake_motto']) . '</div>' : '');
    }

    public function save(int $productId, array $input): void
    {
        self::$saved = $input;

        $motto = $input['fake_motto'] ?? '';

        if (is_string($motto) && $motto !== '') {
            self::$mottos[$productId] = $motto;
        } else {
            unset(self::$mottos[$productId]);
        }
    }

    public function duplicate(int $sourceId, int $copyId): void
    {
        if (isset(self::$mottos[$sourceId])) {
            self::$mottos[$copyId] = self::$mottos[$sourceId] . ' (copy)';
        }
    }

    public function export(int $productId): array
    {
        return isset(self::$mottos[$productId]) ? ['motto' => self::$mottos[$productId]] : [];
    }

    public function import(int $productId, array $data): void
    {
        if (is_string($data['motto'] ?? null)) {
            self::$mottos[$productId] = $data['motto'];
        }
    }

    public function storefrontValues(int $productId): array
    {
        return ['motto' => self::$mottos[$productId] ?? null, 'personalizable' => isset(self::$mottos[$productId])];
    }
}
