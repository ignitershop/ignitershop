<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Models;

use CodeIgniter\Model;
use IgniterShop\Inquiries\Entities\Inquiry;

/**
 * Inquiries are written by InquiryService only.
 */
class InquiryModel extends Model
{
    protected $table          = 'inquiries';
    protected $primaryKey     = 'id';
    protected $returnType     = Inquiry::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_id',
        'number',
        'status',
        'type',
        'product_id',
        'product_name',
        'variant_id',
        'variant_label',
        'quantity',
        'details',
        'note',
        'photos',
        'name',
        'email',
        'phone',
        'user_id',
        'locale',
        'ip_address',
        'submitted_at',
        'price_gross',
        'tax_class_id',
        'production_days',
        'valid_until',
        'quote_message',
        'quote_revision',
        'quoted_at',
        'quoted_by',
        'accepted_at',
        'decline_message',
        'status_changed_at',
        'order_id',
        'ordered_at',
    ];

    public function findByPublicId(string $publicId): ?Inquiry
    {
        if (preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $publicId) !== 1) {
            return null;
        }

        /** @var Inquiry|null $inquiry */
        $inquiry = $this->where('public_id', $publicId)->first();

        return $inquiry;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, Inquiry> by id
     */
    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];

        /** @var list<Inquiry> $rows */
        $rows = $this->whereIn('id', $ids)->findAll();

        foreach ($rows as $inquiry) {
            $found[$inquiry->id] = $inquiry;
        }

        return $found;
    }

    /**
     * One page for the admin list, newest first. The search also looks into
     * the type's details (dimensions, a text to print).
     *
     * @return array{inquiries: list<Inquiry>, total: int}
     */
    public function search(string $status, string $query, int $page, int $perPage, string $type = ''): array
    {
        if ($type !== '') {
            $this->where('type', $type);
        }

        if ($status !== '') {
            $this->where('status', $status);
        }

        if ($query !== '') {
            $this->groupStart()
                ->like('number', $query, 'after')
                ->orLike('email', mb_strtolower($query))
                ->orLike('name', $query)
                ->orLike('product_name', $query)
                // Case-insensitive on its own: a JSON column compares
                // as binary on MySQL
                ->orLike('details', $query, 'both', null, true)
                ->groupEnd();
        }

        $total = $this->countAllResults(false);

        /** @var list<Inquiry> $inquiries */
        $inquiries = $this->orderBy('submitted_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['inquiries' => $inquiries, 'total' => $total];
    }

    /**
     * Inquiries whose quote ended before this date (Y-m-d) and that were
     * not ordered: quoted or accepted.
     *
     * @return list<Inquiry>
     */
    public function expiring(string $today): array
    {
        /** @var list<Inquiry> $inquiries */
        $inquiries = $this->whereIn('status', ['quoted', 'accepted'])
            ->where('valid_until <', $today)
            ->where('order_id')
            ->orderBy('id', 'ASC')
            ->findAll();

        return $inquiries;
    }

    /**
     * Inquiries with photos and without an order that were declined or
     * expired before $closedBefore, or received before $receivedBefore
     * (Y-m-d H:i:s; null skips that condition).
     *
     * @return list<Inquiry>
     */
    public function withPhotosToPrune(?string $closedBefore, ?string $receivedBefore): array
    {
        if ($closedBefore === null && $receivedBefore === null) {
            return [];
        }

        $this->where('photos IS NOT NULL')->where('order_id')->groupStart();

        if ($closedBefore !== null) {
            $this->groupStart()
                ->whereIn('status', ['declined', 'expired'])
                ->where('status_changed_at <', $closedBefore)
                ->groupEnd();
        }

        if ($receivedBefore !== null) {
            $this->orWhere('submitted_at <', $receivedBefore);
        }

        /** @var list<Inquiry> $inquiries */
        $inquiries = $this->groupEnd()->orderBy('id', 'ASC')->findAll();

        return $inquiries;
    }
}
