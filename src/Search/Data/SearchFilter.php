<?php

declare(strict_types=1);

namespace IgniterShop\Search\Data;

use IgniterShop\Search\Enums\FilterOperator;

/**
 * One condition on the documents of an index. Attributes must be among
 * the indexer's filterable attributes. Values are typed scalars, never
 * query syntax: an engine renders them in its own filter language.
 */
final readonly class SearchFilter
{
    /**
     * @param bool|float|int|list<int|string>|string $value
     */
    private function __construct(
        public string $attribute,
        public FilterOperator $operator,
        public array|bool|float|int|string $value,
    ) {
    }

    public static function equals(string $attribute, bool|float|int|string $value): self
    {
        return new self($attribute, FilterOperator::Equals, $value);
    }

    /**
     * @param list<int|string> $values
     */
    public static function in(string $attribute, array $values): self
    {
        return new self($attribute, FilterOperator::In, array_values($values));
    }

    public static function atLeast(string $attribute, float|int $value): self
    {
        return new self($attribute, FilterOperator::AtLeast, $value);
    }

    public static function atMost(string $attribute, float|int $value): self
    {
        return new self($attribute, FilterOperator::AtMost, $value);
    }
}
