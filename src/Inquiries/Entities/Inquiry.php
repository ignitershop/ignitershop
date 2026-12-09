<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Inquiries\Contracts\InquiryTypeInterface;
use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Enums\InquiryStatus;

/**
 * A customer's request of one of the types packages register, and the
 * seller's quote on it. What only its type knows is
 * in `details`; type() reads it.
 *
 * @property Time|null                 $accepted_at
 * @property Time|null                 $created_at
 * @property string|null               $decline_message
 * @property array<string, mixed>|null $details           what the request type asks for (InquiryTypeInterface::details())
 * @property string                    $email
 * @property int                       $id
 * @property string|null               $ip_address
 * @property string                    $locale
 * @property string                    $name
 * @property string|null               $note
 * @property string                    $number
 * @property int|null                  $order_id
 * @property string|null               $order_number      joined in the admin detail
 * @property Time|null                 $ordered_at
 * @property string|null               $phone
 * @property list<string>|null         $photos
 * @property int|null                  $price_gross       quoted unit price, cents incl. VAT
 * @property int|null                  $product_id
 * @property string|null               $product_name
 * @property int|null                  $production_days   working days
 * @property string                    $public_id
 * @property int                       $quantity
 * @property string|null               $quote_message
 * @property int                       $quote_revision
 * @property Time|null                 $quoted_at
 * @property int|null                  $quoted_by
 * @property string                    $status
 * @property Time|null                 $status_changed_at
 * @property Time                      $submitted_at
 * @property int|null                  $tax_class_id
 * @property string                    $type              the key of its InquiryTypeInterface
 * @property Time|null                 $updated_at
 * @property int|null                  $user_id
 * @property string|null               $valid_until       Y-m-d, the last day the quote can be accepted
 * @property int|null                  $variant_id        the chosen variant, null once it is deleted
 * @property string|null               $variant_label
 */
class Inquiry extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'              => 'int',
        'product_id'      => '?int',
        'variant_id'      => '?int',
        'quantity'        => 'int',
        'details'         => '?json-array',
        'photos'          => '?json-array',
        'user_id'         => '?int',
        'price_gross'     => '?int',
        'tax_class_id'    => '?int',
        'production_days' => '?int',
        'quote_revision'  => 'int',
        'quoted_by'       => '?int',
        'order_id'        => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['submitted_at', 'quoted_at', 'accepted_at', 'status_changed_at', 'ordered_at', 'created_at', 'updated_at'];

    public function status(): InquiryStatus
    {
        return InquiryStatus::from($this->status);
    }

    public function hasQuote(): bool
    {
        return $this->price_gross !== null && $this->valid_until !== null;
    }

    public function isDeclined(): bool
    {
        return $this->status() === InquiryStatus::Declined;
    }

    public function isOrdered(): bool
    {
        return $this->order_id !== null;
    }

    /**
     * The quoted price of all pieces, in cents.
     */
    public function totalGross(): int
    {
        return (int) $this->price_gross * $this->quantity;
    }

    /**
     * The end of the last valid day, in the app timezone; null without a quote.
     */
    public function validUntilTime(): ?Time
    {
        if ($this->valid_until === null || $this->valid_until === '') {
            return null;
        }

        return Time::parse($this->valid_until . ' 23:59:59');
    }

    /**
     * Whether the quote's validity has not ended yet.
     */
    public function isValidOn(?Time $now = null): bool
    {
        $until = $this->validUntilTime();

        return $until instanceof Time && ! ($now ?? Time::now())->isAfter($until);
    }

    /**
     * The customer can accept it now: quoted, still valid, not ordered.
     */
    public function canBeAccepted(?Time $now = null): bool
    {
        return $this->status() === InquiryStatus::Quoted && $this->hasQuote() && $this->isValidOn($now) && ! $this->isOrdered();
    }

    /**
     * Already accepted, but not ordered yet and still valid: the customer may
     * put it into a cart again (e.g. in another browser).
     */
    public function canBeAddedAgain(?Time $now = null): bool
    {
        return $this->status() === InquiryStatus::Accepted && $this->hasQuote() && $this->isValidOn($now) && ! $this->isOrdered();
    }

    /**
     * Its type; a neutral stand-in when the type is no longer registered.
     */
    public function type(): InquiryTypeInterface
    {
        return service('inquiryTypes')->find((string) $this->type);
    }

    /**
     * One value of the type's details, or null.
     */
    public function detail(string $key): mixed
    {
        return $this->detailValues()[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detailValues(): array
    {
        $details = $this->details;

        return is_array($details) ? $details : [];
    }

    /**
     * What the customer asked for beyond the product, variant, quantity and
     * note, as its type shows it.
     *
     * @return list<InquiryDetail>
     */
    public function detailRows(?string $locale = null): array
    {
        return $this->type()->detailRows($this, $locale);
    }

    /**
     * A text that may differ by type: the type's own wording of
     * `Inquiries.<key>` when it has one, else the shared text.
     *
     * @param array<int|string, mixed> $args
     */
    public function text(string $key, array $args = [], ?string $locale = null): string
    {
        return $this->type()->text($key, $args, $locale);
    }

    /**
     * What the request is about in one line, for lists.
     */
    public function summary(int $length = 60): string
    {
        return $this->type()->summary($this, $length);
    }

    /**
     * What the order line is personalised with, verbatim (a text to
     * print), or null.
     */
    public function personalization(?string $locale = null): ?string
    {
        return $this->type()->personalization($this, $locale);
    }

    /**
     * The description of the cart and order line: what the type says first
     * (the dimensions, that it is gift-wrapped), the chosen variant and the
     * quote number.
     */
    public function lineDescription(?string $locale = null): string
    {
        $parts = [$this->type()->lineLabel($this, $locale)];

        if ($this->variant_label !== null && $this->variant_label !== '') {
            $parts[] = $this->variant_label;
        }

        $parts[] = lang('Inquiries.lineReference', [$this->number], $locale);

        return mb_substr(implode(', ', $parts), 0, 255);
    }

    /**
     * @return list<string>
     */
    public function photoPaths(): array
    {
        $photos = $this->photos;

        return is_array($photos) ? array_values(array_filter($photos, is_string(...))) : [];
    }
}
