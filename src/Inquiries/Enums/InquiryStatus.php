<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Enums;

/**
 * Status of a customer request:
 *
 *     new → quoted → accepted
 *            ↘ declined, expired
 *
 * - new: submitted, waiting for the seller's quote
 * - quoted: the quote was e-mailed; the seller may revise it (sent again)
 * - accepted: the customer put it into the cart ("Order"), once, before
 *   the quote's validity ended
 * - declined: the seller will not make it (from new, quoted, or accepted
 *   while not ordered)
 * - expired: the validity ended before it was ordered (inquiries:expire);
 *   the seller may send a new quote
 */
enum InquiryStatus: string
{
    case New      = 'new';
    case Quoted   = 'quoted';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired  = 'expired';

    /**
     * Whether the seller can send (or revise) a quote.
     */
    public function canQuote(): bool
    {
        return in_array($this, [self::New, self::Quoted, self::Expired], true);
    }

    public function canDecline(): bool
    {
        return in_array($this, [self::New, self::Quoted, self::Accepted], true);
    }

    /**
     * Whether the expire job may close it once its validity ended.
     */
    public function canExpire(): bool
    {
        return in_array($this, [self::Quoted, self::Accepted], true);
    }

    public function isFinal(): bool
    {
        return $this === self::Declined;
    }

    public function label(?string $locale = null): string
    {
        return lang('Inquiries.status.' . $this->value, [], $locale);
    }

    /**
     * Tabler badge colour.
     */
    public function badge(): string
    {
        return match ($this) {
            self::New      => 'bg-blue-lt',
            self::Quoted   => 'bg-yellow-lt',
            self::Accepted => 'bg-green-lt',
            self::Declined => 'bg-red-lt',
            self::Expired  => 'bg-secondary-lt',
        };
    }
}
