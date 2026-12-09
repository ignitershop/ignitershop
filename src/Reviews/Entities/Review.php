<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Reviews\Enums\ReviewStatus;

/**
 * A product review. `order_item_id` is set when it was written for a line
 * of the customer's order, i.e. a verified purchase.
 *
 * @property Time|null   $approved_at
 * @property string      $author_name   as shown, e.g. "Jana K."
 * @property string      $body
 * @property Time|null   $created_at
 * @property int|null    $customer_id
 * @property int         $id
 * @property string|null $ip_address
 * @property string      $locale
 * @property int|null    $order_item_id
 * @property int         $product_id
 * @property string|null $product_name  joined by the admin list
 * @property string      $public_id
 * @property int         $rating        1 to 5
 * @property Time|null   $rejected_at
 * @property Time|null   $replied_at
 * @property string|null $reply         the seller's public answer
 * @property string      $status
 * @property string|null $title
 * @property Time|null   $updated_at
 * @property int|null    $variant_id
 * @property string|null $variant_label
 */
class Review extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'            => 'int',
        'product_id'    => 'int',
        'variant_id'    => '?int',
        'order_item_id' => '?int',
        'customer_id'   => '?int',
        'rating'        => 'int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['approved_at', 'rejected_at', 'replied_at', 'created_at', 'updated_at'];

    public function status(): ReviewStatus
    {
        return ReviewStatus::from($this->status);
    }

    public function isApproved(): bool
    {
        return $this->status() === ReviewStatus::Approved;
    }

    public function isPending(): bool
    {
        return $this->status() === ReviewStatus::Pending;
    }

    public function isVerifiedPurchase(): bool
    {
        return $this->order_item_id !== null;
    }

    public function hasReply(): bool
    {
        return $this->reply !== null && trim($this->reply) !== '';
    }

    public function hasTitle(): bool
    {
        return $this->title !== null && trim($this->title) !== '';
    }
}
