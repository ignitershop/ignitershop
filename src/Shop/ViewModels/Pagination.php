<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use InvalidArgumentException;

/**
 * Page arithmetic for a listing. Page numbers start at 1.
 *
 * @internal
 */
final readonly class Pagination
{
    public function __construct(
        public int $page,
        public int $perPage,
        public int $total,
    ) {
        if ($page < 1 || $perPage < 1 || $total < 0) {
            throw new InvalidArgumentException('Page and page size must be positive and the total not negative.');
        }
    }

    /**
     * The page number from a query string value: anything but a positive
     * integer is page 1.
     */
    public static function pageFrom(mixed $value): int
    {
        if (is_string($value) && preg_match('/^[1-9]\d{0,8}$/', $value) === 1) {
            return (int) $value;
        }

        return 1;
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * At least 1, so an empty listing still has a page.
     */
    public function pageCount(): int
    {
        return max(1, intdiv($this->total + $this->perPage - 1, $this->perPage));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount();
    }
}
