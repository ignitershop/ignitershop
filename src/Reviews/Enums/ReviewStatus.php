<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Enums;

/**
 * Moderation state of a review. Only approved reviews are public and count
 * in the product's rating. The staff may move a review between approved
 * and rejected at any time.
 */
enum ReviewStatus: string
{
    case Pending  = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(?string $locale = null): string
    {
        return lang('Reviews.status.' . $this->value, [], $locale);
    }

    /**
     * Tabler badge colour in the admin.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Pending  => 'bg-yellow-lt',
            self::Approved => 'bg-green-lt',
            self::Rejected => 'bg-red-lt',
        };
    }
}
