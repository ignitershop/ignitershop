<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Enums;

/**
 * Status of a complaint:
 *
 *     received → in_progress → resolved or rejected
 *
 * A complaint may also be resolved or rejected straight away. Resolved and
 * rejected are final and need a resolution text for the customer.
 */
enum ComplaintStatus: string
{
    case Received   = 'received';
    case InProgress = 'in_progress';
    case Resolved   = 'resolved';
    case Rejected   = 'rejected';

    /**
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Received                 => [self::InProgress, self::Resolved, self::Rejected],
            self::InProgress               => [self::Resolved, self::Rejected],
            self::Resolved, self::Rejected => [],
        };
    }

    public function canChangeTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    public function needsResolution(): bool
    {
        return $this->isFinal();
    }

    public function label(?string $locale = null): string
    {
        return lang('Returns.complaintStatus.' . $this->value, [], $locale);
    }

    /**
     * Tabler classes of the status badge: the colour only, the label is
     * always shown as text.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Received   => 'bg-yellow-lt',
            self::InProgress => 'bg-blue-lt',
            self::Resolved   => 'bg-green-lt',
            self::Rejected   => 'bg-red-lt',
        };
    }
}
