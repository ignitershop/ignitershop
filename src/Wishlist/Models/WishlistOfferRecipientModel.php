<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Models;

use CodeIgniter\Model;

/**
 * Who an offer was e-mailed to (WishlistOfferMailer).
 */
class WishlistOfferRecipientModel extends Model
{
    protected $table          = 'wishlist_offer_recipients';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $updatedField   = '';
    protected $allowedFields  = [
        'offer_id',
        'customer_id',
        'locale',
        'sent_at',
    ];
    protected $validationRules = [
        'offer_id'    => 'required|is_natural_no_zero',
        'customer_id' => 'required|is_natural_no_zero',
        'locale'      => 'required|max_length[10]|alpha_dash',
        'sent_at'     => 'permit_empty|valid_date',
    ];
}
