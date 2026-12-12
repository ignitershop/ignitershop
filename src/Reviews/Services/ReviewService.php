<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Reviews\Config\ReviewPhotos;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Entities\ReviewPhoto;
use IgniterShop\Reviews\Enums\ReviewStatus;
use IgniterShop\Reviews\Exceptions\ReviewException;
use IgniterShop\Reviews\Libraries\AuthorName;
use IgniterShop\Reviews\Libraries\ReviewPhotoFiles;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Models\ReviewPhotoModel;
use Michalsn\CodeIgniterUuid\Uuid;
use Throwable;

/**
 * Writing and moderating reviews. A review always comes from a line of a
 * sent order (a verified purchase), one per product of the order. Every
 * status change recounts the product's stars (ReviewStats) and fires
 * `review.changed` (Review, string action) for other domains.
 *
 * @internal
 */
final readonly class ReviewService
{
    public const string EVENT = 'review.changed';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private ReviewModel $reviews;
    private ReviewPhotoModel $photos;
    private ReviewStats $stats;
    private ReviewsConfig $config;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?ReviewsConfig $config = null, ?BaseConnection $db = null)
    {
        $this->config  = $config ?? ReviewsConfig::current();
        $this->db      = $db ?? db_connect();
        $this->reviews = model(ReviewModel::class, false);
        $this->photos  = model(ReviewPhotoModel::class, false);
        $this->stats   = new ReviewStats($this->db);
    }

    /**
     * Whether the order may be reviewed: it has been sent.
     */
    public static function canReview(Order $order): bool
    {
        return in_array($order->status(), [Status::Shipped, Status::Completed], true);
    }

    /**
     * The order's products that can be reviewed (the variant still exists),
     * one line per product, with the review written for it, if any.
     *
     * @return list<array{item: OrderItem, productId: int, review: Review|null}>
     */
    public function reviewable(Order $order): array
    {
        $items    = model(OrderItemModel::class, false)->forOrder((int) $order->id);
        $products = $this->productsOfVariants(array_values(array_filter(array_map(static fn (OrderItem $item): ?int => $item->variant_id, $items))));
        $reviews  = $this->reviewsOfOrder((int) $order->id);
        $lines    = [];

        foreach ($items as $item) {
            $productId = $item->variant_id === null ? null : ($products[$item->variant_id] ?? null);

            if ($productId === null || isset($lines[$productId])) {
                continue;
            }

            $lines[$productId] = ['item' => $item, 'productId' => $productId, 'review' => $reviews[$productId] ?? null];
        }

        return array_values($lines);
    }

    /**
     * The author name to suggest: the billing name shortened ("Jana N.").
     */
    public static function suggestedName(Order $order): string
    {
        return AuthorName::short($order->billing_address['name'] ?? '');
    }

    /**
     * Stores a review of one line of the order.
     *
     * @param array<string, mixed> $input  rating, title, body, name
     * @param list<string>         $photos readable uploaded files (UploadedFile::getTempName() after isValid())
     *
     * @throws ReviewException
     */
    public function submit(Order $order, int $orderItemId, array $input, ?string $ipAddress = null, array $photos = []): Review
    {
        if (! self::canReview($order)) {
            throw ReviewException::forKey('order', 'orderNotReady');
        }

        $line = null;

        foreach ($this->reviewable($order) as $candidate) {
            if ((int) $candidate['item']->id === $orderItemId) {
                $line = $candidate;
            }
        }

        if ($line === null) {
            throw ReviewException::forKey('item', 'notReviewable');
        }

        if ($line['review'] instanceof Review) {
            throw ReviewException::forKey('item', 'duplicate');
        }

        $data = $this->validate($input);

        if (count($photos) > $this->config->maxPhotos) {
            throw ReviewException::forKey('photos', 'photosTooMany', [$this->config->maxPhotos]);
        }

        $now  = Time::now();
        $live = $this->config->autoApprove;
        // Processed before anything is stored: a bad photo stops the review.
        // A review that waits for moderation gets them outside the web root.
        $stored = $this->storePhotos($photos, $live);

        try {
            $this->db->transStart();
            $id = $this->insertReview($order, $line, $data, $live, $now, $ipAddress);

            foreach ($stored as $position => $photo) {
                $saved = $this->photos->insert([
                    'review_id' => $id,
                    'path'      => $photo['path'],
                    'width'     => $photo['width'],
                    'height'    => $photo['height'],
                    'has_webp'  => $photo['hasWebp'] ? 1 : 0,
                    'position'  => $position,
                ]);

                if ($saved === false) {
                    throw ReviewException::withErrors($this->photos->errors());
                }
            }

            $this->db->transComplete();

            if (! $this->db->transStatus()) {
                throw ReviewException::forKey('item', 'notReviewable');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();

            foreach ($stored as $photo) {
                ImageProcessor::unlinkAll($photo['files']);
            }

            throw $e;
        }

        $review = $this->find($id);

        if ($live) {
            $this->stats->refresh($review->product_id);
        }

        Events::trigger(self::EVENT, $review, 'submitted');

        return $review;
    }

    public function approve(Review $review): Review
    {
        return $this->changeStatus($review, ReviewStatus::Approved);
    }

    public function reject(Review $review): Review
    {
        return $this->changeStatus($review, ReviewStatus::Rejected);
    }

    /**
     * The seller's public reply; an empty one removes it.
     */
    public function reply(Review $review, string $reply): Review
    {
        $reply = trim($reply);

        if (mb_strlen($reply) > $this->config->replyMaxLength) {
            throw ReviewException::withErrors(['reply' => lang('Validation.max_length', ['field' => lang('Reviews.admin.replyLabel'), 'param' => $this->config->replyMaxLength])]);
        }

        $this->reviews->update($review->id, [
            'reply'      => $reply === '' ? null : $reply,
            'replied_at' => $reply === '' ? null : Time::now()->toDateTimeString(),
        ]);

        $review = $this->find((int) $review->id);
        Events::trigger(self::EVENT, $review, 'replied');

        return $review;
    }

    public function delete(Review $review): void
    {
        // The rows go with the review (foreign key); the files go here
        $files = new ReviewPhotoFiles();

        foreach ($this->photos->ofReviews([(int) $review->id])[(int) $review->id] ?? [] as $photo) {
            ImageProcessor::unlinkAll($files->all($photo));
        }

        $this->reviews->delete($review->id);
        $this->stats->refresh($review->product_id);
        Events::trigger(self::EVENT, $review, 'deleted');
    }

    /**
     * GDPR erasure of a customer (`customer.erased`): their reviews stay
     * with the rating and text, but the author name becomes a neutral one in
     * the review's language, the IP address goes, and the photos go with
     * their files.
     */
    public function forgetCustomer(int $customerId): void
    {
        /** @var list<Review> $reviews */
        $reviews = $this->reviews->where('customer_id', $customerId)->findAll();

        if ($reviews === []) {
            return;
        }

        $ids   = array_map(static fn (Review $review): int => (int) $review->id, $reviews);
        $files = new ReviewPhotoFiles();

        foreach ($this->photos->ofReviews($ids) as $photos) {
            foreach ($photos as $photo) {
                ImageProcessor::unlinkAll($files->all($photo));
            }
        }

        $this->photos->whereIn('review_id', $ids)->delete();

        foreach ($reviews as $review) {
            $this->reviews->update($review->id, [
                'author_name' => lang('Reviews.erasedAuthor', [], $review->locale),
                'ip_address'  => null,
            ]);
        }
    }

    /**
     * Daily (`reviews:prune-photos`): takes any photo of a review that is
     * not approved out of the public folder (a move that failed earlier,
     * photos stored before they were hidden), then deletes the photos, files
     * and rows, of reviews rejected more than ReviewPhotos::$rejectedPhotoDays
     * ago.
     *
     * @return int photos deleted
     */
    public function prunePhotos(?Time $now = null): int
    {
        $config = config(ReviewPhotos::class);
        $files  = new ReviewPhotoFiles($config);

        foreach ($this->photos->ofUnpublished() as $photo) {
            $files->hide($photo);
        }

        $days = $config->rejectedPhotoDays;

        if ($days === null || $days <= 0) {
            return 0;
        }

        $photos = $this->photos->ofUnpublished(($now ?? Time::now())->subDays($days)->toDateTimeString());

        foreach ($photos as $photo) {
            ImageProcessor::unlinkAll($files->all($photo));
        }

        if ($photos !== []) {
            $this->photos->delete(array_map(static fn (ReviewPhoto $photo): int => (int) $photo->id, $photos));
        }

        return count($photos);
    }

    public function find(int $id): Review
    {
        $review = $this->reviews->find($id);

        if (! $review instanceof Review) {
            throw ReviewException::forKey('item', 'notReviewable');
        }

        return $review;
    }

    /**
     * @param array{item: OrderItem, productId: int, review: Review|null}   $line
     * @param array{rating: int, title: string, body: string, name: string} $data
     */
    private function insertReview(Order $order, array $line, array $data, bool $live, Time $now, ?string $ipAddress): int
    {
        $id = $this->reviews->insert([
            'public_id'     => (new Uuid())->ulid()->toBase32(),
            'product_id'    => $line['productId'],
            'variant_id'    => $line['item']->variant_id,
            'order_item_id' => (int) $line['item']->id,
            'customer_id'   => (int) $order->customer_id,
            'author_name'   => $data['name'],
            'rating'        => $data['rating'],
            'title'         => $data['title'] === '' ? null : $data['title'],
            'body'          => $data['body'],
            'status'        => $live ? ReviewStatus::Approved->value : ReviewStatus::Pending->value,
            'variant_label' => $line['item']->variant_label,
            'locale'        => (string) $order->locale,
            'ip_address'    => $ipAddress,
            'approved_at'   => $live ? $now->toDateTimeString() : null,
        ]);

        return (int) $id;
    }

    /**
     * Each upload checked and re-encoded (ImageProcessor); on any failure
     * the files already written are removed. The renditions go to the
     * public folder only for a published review (ReviewPhotoFiles).
     *
     * @param list<string> $files
     *
     * @return list<array{path: string, width: int, height: int, hasWebp: bool, files: list<string>}>
     *
     * @throws ReviewException
     */
    private function storePhotos(array $files, bool $public): array
    {
        $processor = (new ReviewPhotoFiles())->processor($public);
        $stored    = [];

        foreach ($files as $file) {
            try {
                $stored[] = $processor->store($file);
            } catch (CatalogValidationException $e) {
                foreach ($stored as $photo) {
                    ImageProcessor::unlinkAll($photo['files']);
                }

                throw ReviewException::withErrors(['photos' => implode(' ', $e->getErrors())]);
            }
        }

        return $stored;
    }

    private function changeStatus(Review $review, ReviewStatus $status): Review
    {
        $this->reviews->update($review->id, [
            'status'      => $status->value,
            'approved_at' => $status === ReviewStatus::Approved ? Time::now()->toDateTimeString() : null,
            'rejected_at' => $status === ReviewStatus::Rejected ? Time::now()->toDateTimeString() : null,
        ]);
        $this->stats->refresh($review->product_id);

        $review = $this->find((int) $review->id);
        $this->movePhotos($review, $status === ReviewStatus::Approved);
        Events::trigger(self::EVENT, $review, $status->value);

        return $review;
    }

    /**
     * Only an approved review's photos are in the public folder.
     */
    private function movePhotos(Review $review, bool $public): void
    {
        $files = new ReviewPhotoFiles();

        foreach ($this->photos->ofReviews([(int) $review->id])[(int) $review->id] ?? [] as $photo) {
            $public ? $files->publish($photo) : $files->hide($photo);
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{rating: int, title: string, body: string, name: string}
     *
     * @throws ReviewException
     */
    private function validate(array $input): array
    {
        $text = static fn (string $key): string => trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : '');
        $data = [
            'rating' => $text('rating'),
            'title'  => $text('title'),
            'body'   => $text('body'),
            'name'   => (string) preg_replace('/\s+/u', ' ', $text('name')),
        ];

        $validation = service('validation', null, false);
        $validation->setRules([
            'rating' => ['label' => lang('Reviews.order.rating'), 'rules' => 'required|in_list[1,2,3,4,5]', 'errors' => ['required' => lang('Reviews.errors.rating'), 'in_list' => lang('Reviews.errors.rating')]],
            'title'  => ['label' => lang('Reviews.order.titleField'), 'rules' => 'permit_empty|max_length[' . $this->config->titleMaxLength . ']'],
            'body'   => ['label' => lang('Reviews.order.body'), 'rules' => 'required|min_length[' . $this->config->bodyMinLength . ']|max_length[' . $this->config->bodyMaxLength . ']'],
            'name'   => ['label' => lang('Reviews.order.name'), 'rules' => 'required|max_length[' . $this->config->nameMaxLength . ']'],
        ]);

        if (! $validation->run($data)) {
            throw ReviewException::withErrors($validation->getErrors());
        }

        return ['rating' => (int) $data['rating'], 'title' => $data['title'], 'body' => $data['body'], 'name' => $data['name']];
    }

    /**
     * @param list<int> $variantIds
     *
     * @return array<int, int> variant id => product id
     */
    private function productsOfVariants(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = $this->db->table('product_variants')->select('id, product_id')->whereIn('id', $variantIds)->get()->getResultArray();

        return array_map(intval(...), array_column($rows, 'product_id', 'id'));
    }

    /**
     * @return array<int, Review> product id => review
     */
    private function reviewsOfOrder(int $orderId): array
    {
        $reviews = $this->reviews->select('reviews.*')
            ->join('order_items', 'order_items.id = reviews.order_item_id')
            ->where('order_items.order_id', $orderId)
            ->findAll();

        $byProduct = [];

        foreach ($reviews as $review) {
            $byProduct[$review->product_id] = $review;
        }

        return $byProduct;
    }
}
