<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Models;

use CodeIgniter\Model;
use IgniterShop\Reviews\Entities\ReviewPhoto;
use IgniterShop\Reviews\Enums\ReviewStatus;

/**
 * Write photos through ReviewService, which owns the files.
 */
class ReviewPhotoModel extends Model
{
    protected $table           = 'review_photos';
    protected $primaryKey      = 'id';
    protected $returnType      = ReviewPhoto::class;
    protected $useTimestamps   = true;
    protected $allowedFields   = ['review_id', 'path', 'width', 'height', 'has_webp', 'position'];
    protected $validationRules = [
        'review_id' => 'required|is_natural_no_zero',
        'path'      => 'required|max_length[64]|regex_match[/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9\/._-]*$/]',
        'width'     => 'permit_empty|is_natural',
        'height'    => 'permit_empty|is_natural',
        'has_webp'  => 'permit_empty|in_list[0,1]',
        'position'  => 'permit_empty|integer',
    ];

    /**
     * Photos of the given reviews in order, by review id.
     *
     * @param list<int> $reviewIds
     *
     * @return array<int, list<ReviewPhoto>>
     */
    public function ofReviews(array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }

        $byReview = [];

        foreach ($this->whereIn('review_id', $reviewIds)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll() as $photo) {
            $byReview[$photo->review_id][] = $photo;
        }

        return $byReview;
    }

    /**
     * Photos of reviews that are not approved, optionally only of those
     * rejected before a time.
     *
     * @return list<ReviewPhoto>
     */
    public function ofUnpublished(?string $rejectedBefore = null): array
    {
        $this->select('review_photos.*')
            ->join('reviews', 'reviews.id = review_photos.review_id')
            ->where('reviews.status !=', ReviewStatus::Approved->value);

        if ($rejectedBefore !== null) {
            $this->where('reviews.status', ReviewStatus::Rejected->value)
                ->where('reviews.rejected_at <', $rejectedBefore);
        }

        /** @var list<ReviewPhoto> $photos */
        $photos = $this->orderBy('review_photos.id', 'ASC')->findAll();

        return $photos;
    }
}
