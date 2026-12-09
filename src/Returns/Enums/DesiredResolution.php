<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Enums;

/**
 * What the customer asks for in a complaint.
 */
enum DesiredResolution: string
{
    case Repair      = 'repair';
    case Replacement = 'replacement';
    case Discount    = 'discount';
    case Refund      = 'refund';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(?string $locale = null): string
    {
        return lang('Returns.desiredResolution.' . $this->value, [], $locale);
    }
}
