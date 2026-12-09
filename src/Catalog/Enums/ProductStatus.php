<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Enums;

enum ProductStatus: string
{
    case Draft    = 'draft';
    case Active   = 'active';
    case Archived = 'archived';

    /**
     * The values as a comma-separated list, for the in_list validation rule.
     */
    public static function list(): string
    {
        return implode(',', array_column(self::cases(), 'value'));
    }

    public function label(): string
    {
        return lang('Catalog.status.' . $this->value);
    }

    /**
     * Tabler classes of the status badge: the colour only, the label is
     * always shown as text.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Draft    => 'bg-yellow-lt',
            self::Active   => 'bg-green-lt',
            self::Archived => 'bg-secondary-lt',
        };
    }
}
