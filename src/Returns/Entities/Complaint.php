<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Enums\DesiredResolution;

/**
 * A complaint (reklamácia) about one order line.
 *
 * @property Time|null   $created_at
 * @property string      $description
 * @property string      $desired_resolution
 * @property Time        $due_at
 * @property string      $email
 * @property int         $id
 * @property string|null $ip_address
 * @property string      $item_name
 * @property string      $locale
 * @property string      $name
 * @property string      $number
 * @property int         $order_id
 * @property int|null    $order_item_id
 * @property string|null $order_number       joined in admin lists
 * @property string|null $photo_path         @deprecated the first photo only, kept for a rollback; read ComplaintPhotoModel::forComplaint()
 * @property string      $public_id
 * @property string|null $resolution
 * @property Time|null   $resolved_at
 * @property string      $sku
 * @property string      $status
 * @property Time|null   $status_changed_at
 * @property Time        $submitted_at
 * @property Time|null   $updated_at
 * @property string|null $variant_label
 */
class Complaint extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'            => 'int',
        'order_id'      => 'int',
        'order_item_id' => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['submitted_at', 'due_at', 'resolved_at', 'status_changed_at', 'created_at', 'updated_at'];

    public function status(): ComplaintStatus
    {
        return ComplaintStatus::from($this->status);
    }

    public function desiredResolution(): DesiredResolution
    {
        return DesiredResolution::from($this->desired_resolution);
    }

    /**
     * @deprecated use ComplaintPhotoModel::forComplaint(); this only knows the first photo
     */
    public function hasPhoto(): bool
    {
        return $this->photo_path !== null && $this->photo_path !== '';
    }

    /**
     * Still open after its handling deadline.
     */
    public function isOverdue(?Time $now = null): bool
    {
        return ! $this->status()->isFinal() && ($now ?? Time::now())->isAfter($this->due_at);
    }
}
