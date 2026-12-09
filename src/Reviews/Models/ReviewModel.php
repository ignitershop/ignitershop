<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Models;

use CodeIgniter\Model;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Enums\ReviewStatus;

/**
 * Reviews are written by ReviewService only.
 */
class ReviewModel extends Model
{
    protected $table          = 'reviews';
    protected $primaryKey     = 'id';
    protected $returnType     = Review::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'product_id',
        'variant_id',
        'order_item_id',
        'customer_id',
        'author_name',
        'rating',
        'title',
        'body',
        'status',
        'variant_label',
        'reply',
        'replied_at',
        'locale',
        'ip_address',
        'approved_at',
        'rejected_at',
    ];

    /**
     * Approved reviews of a product, newest first.
     *
     * @return list<Review>
     */
    public function approvedFor(int $productId, int $limit, int $offset = 0): array
    {
        /** @var list<Review> $reviews */
        $reviews = $this->where('product_id', $productId)
            ->where('status', ReviewStatus::Approved->value)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($limit, $offset);

        return $reviews;
    }

    /**
     * Reviews of the given order lines, order item id => review.
     *
     * @param list<int> $orderItemIds
     *
     * @return array<int, Review>
     */
    public function forOrderItems(array $orderItemIds): array
    {
        if ($orderItemIds === []) {
            return [];
        }

        $byItem = [];

        foreach ($this->whereIn('order_item_id', $orderItemIds)->findAll() as $review) {
            assert($review instanceof Review);
            $byItem[(int) $review->order_item_id] = $review;
        }

        return $byItem;
    }

    public function countPending(): int
    {
        return $this->where('status', ReviewStatus::Pending->value)->countAllResults();
    }

    /**
     * One page for the admin list, newest first, with the product name in
     * the given locale.
     *
     * @return array{reviews: list<Review>, total: int}
     */
    public function search(string $status, int $page, int $perPage, string $locale, ?int $id = null): array
    {
        $this->select('reviews.*, pt.name AS product_name')
            ->join('product_translations pt', 'pt.product_id = reviews.product_id AND pt.locale = ' . $this->db->escape($locale), 'left');

        if ($status !== '') {
            $this->where('reviews.status', $status);
        }

        if ($id !== null) {
            $this->where('reviews.id', $id);
        }

        $total = $this->countAllResults(false);

        /** @var list<Review> $reviews */
        $reviews = $this->orderBy('reviews.created_at', 'DESC')
            ->orderBy('reviews.id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['reviews' => $reviews, 'total' => $total];
    }
}
