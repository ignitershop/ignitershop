<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Enums;

/**
 * Why a variant's stock changed (stock_movements.reason).
 */
enum StockReason: string
{
    case Order          = 'order';
    case OrderCancelled = 'order_cancelled';
    case Return         = 'return';
    case Manual         = 'manual';
    case Import         = 'import';
    case Csv            = 'csv';
    case QuickEdit      = 'quick_edit';
    case Correction     = 'correction';

    /**
     * The reasons an admin may pick when changing stock by hand.
     *
     * @return list<self>
     */
    public static function manualChoices(): array
    {
        return [self::Manual, self::Correction];
    }

    public function label(): string
    {
        return lang('Catalog.stock.reasons.' . $this->value);
    }
}
