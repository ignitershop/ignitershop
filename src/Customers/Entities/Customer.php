<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

/**
 * @property Time|null   $anonymised_at
 * @property string|null $company_id
 * @property string|null $company_name
 * @property Time|null   $created_at
 * @property Time|null   $deleted_at
 * @property string      $email
 * @property string|null $first_name
 * @property int|null    $id
 * @property string|null $last_name
 * @property Time|null   $marketing_consent_at
 * @property string|null $phone
 * @property string|null $tax_id
 * @property Time|null   $updated_at
 * @property int|null    $user_id
 * @property string|null $vat_id
 */
class Customer extends Entity
{
    protected $dates = ['marketing_consent_at', 'anonymised_at', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'id'      => '?integer',
        'user_id' => '?integer',
    ];

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    public function isAnonymised(): bool
    {
        return $this->anonymised_at !== null;
    }

    public function hasMarketingConsent(): bool
    {
        return $this->marketing_consent_at !== null;
    }

    public function getFullName(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));
    }
}
