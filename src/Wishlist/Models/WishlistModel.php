<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Models;

use CodeIgniter\Model;
use IgniterShop\Wishlist\Entities\Wishlist;

/**
 * Write to wishlists through WishlistService; this model is for reading
 * and the plain writes the service makes.
 */
class WishlistModel extends Model
{
    protected $table          = 'wishlists';
    protected $primaryKey     = 'id';
    protected $returnType     = Wishlist::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'user_id',
        'locale',
    ];
    protected $validationRules = [
        'id'        => 'permit_empty|is_natural_no_zero',
        'public_id' => 'required|exact_length[26]|regex_match[/^[0-9A-HJKMNP-TV-Z]{26}$/]|is_unique[wishlists.public_id,id,{id}]',
        'user_id'   => 'permit_empty|is_natural_no_zero',
        'locale'    => 'required|max_length[10]|alpha_dash',
    ];

    public function findByPublicId(string $publicId): ?Wishlist
    {
        $wishlist = $this->where('public_id', $publicId)->first();

        return $wishlist instanceof Wishlist ? $wishlist : null;
    }

    public function findForUser(int $userId): ?Wishlist
    {
        $wishlist = $this->where('user_id', $userId)->first();

        return $wishlist instanceof Wishlist ? $wishlist : null;
    }
}
