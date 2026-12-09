<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use IgniterShop\Catalog\Contracts\ProductExtensionInterface;
use Override;

/**
 * A second product extension for the registry tests: a "can be
 * gift-wrapped" box that stores nothing.
 */
final class FakeGiftWrapExtension implements ProductExtensionInterface
{
    #[Override]
    public function key(): string
    {
        return 'gift_wrap';
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    #[Override]
    public function rules(): array
    {
        return ['gift_wrap' => ['label' => 'Gift wrap', 'rules' => 'permit_empty|in_list[0,1]']];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function formValues(int $productId): array
    {
        return ['gift_wrap' => '0'];
    }

    /**
     * @param array<string, mixed>  $values
     * @param array<string, string> $errors
     */
    #[Override]
    public function formFields(array $values, array $errors): string
    {
        return '';
    }

    /**
     * @param array<string, mixed> $input
     */
    #[Override]
    public function save(int $productId, array $input): void
    {
    }

    #[Override]
    public function duplicate(int $sourceId, int $copyId): void
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function export(int $productId): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[Override]
    public function import(int $productId, array $data): void
    {
    }

    /**
     * @return array<string, bool|float|int|string|null>
     */
    #[Override]
    public function storefrontValues(int $productId): array
    {
        return [];
    }
}
