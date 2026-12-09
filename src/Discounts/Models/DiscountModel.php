<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use IgniterShop\Audit\Models\Auditable;
use IgniterShop\Discounts\Entities\Discount;
use IgniterShop\Discounts\Enums\DiscountType;
use Michalsn\CodeIgniterTranslatable\Traits\HasTranslations;

/**
 * Discount rules. `used_count` is not writable here: only DiscountUsage
 * changes it, under a row lock.
 */
class DiscountModel extends Model
{
    use Auditable;
    use HasTranslations;

    protected $table         = 'discounts';
    protected $primaryKey    = 'id';
    protected $returnType    = Discount::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'type',
        'value',
        'scope',
        'min_goods_gross',
        'starts_at',
        'ends_at',
        'usage_limit',
        'usage_limit_per_customer',
        'first_order_only',
        'logged_in_only',
        'is_active',
    ];
    protected $validationRules = [
        'id'                       => 'permit_empty|is_natural_no_zero',
        'code'                     => 'permit_empty|max_length[64]|regex_match[/\A[A-Z0-9_-]+\z/]',
        'type'                     => 'required|in_list[percentage,fixed_amount,free_shipping]',
        'value'                    => 'required|is_natural',
        'scope'                    => 'required|in_list[order,categories,products]',
        'min_goods_gross'          => 'permit_empty|is_natural',
        'starts_at'                => 'permit_empty|valid_date[Y-m-d H:i:s]',
        'ends_at'                  => 'permit_empty|valid_date[Y-m-d H:i:s]',
        'usage_limit'              => 'permit_empty|is_natural_no_zero',
        'usage_limit_per_customer' => 'permit_empty|is_natural_no_zero',
        'first_order_only'         => 'permit_empty|in_list[0,1]',
        'logged_in_only'           => 'permit_empty|in_list[0,1]',
        'is_active'                => 'permit_empty|in_list[0,1]',
    ];

    /**
     * A page of discounts for the admin, newest first, with all
     * translations.
     *
     * @param array{q?: string, status?: string, type?: string} $filters
     *
     * @return array{discounts: list<Discount>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        $this->applyFilters($filters);
        $total = $this->countAllResults(false);

        /** @var list<Discount> $discounts */
        $discounts = $this->withAllTranslations()
            ->orderBy('discounts.id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['discounts' => $discounts, 'total' => $total];
    }

    protected function initialize(): void
    {
        $this->initTranslations(DiscountTranslationModel::class);
        $this->initAuditable('discount');
    }

    /**
     * @param array{q?: string, status?: string, type?: string} $filters
     */
    private function applyFilters(array $filters): void
    {
        $q = trim($filters['q'] ?? '');

        if ($q !== '') {
            $ids = $this->db->table('discount_translations')->select('discount_id')->like('name', $q);

            $this->groupStart()
                ->like('discounts.code', strtoupper($q))
                ->orWhereIn('discounts.id', $ids)
                ->groupEnd();
        }

        $type = DiscountType::tryFrom($filters['type'] ?? '');

        if ($type !== null) {
            $this->where('discounts.type', $type->value);
        }

        $now = Time::now()->toDateTimeString();

        match ($filters['status'] ?? '') {
            Discount::STATUS_INACTIVE  => $this->where('discounts.is_active', 0),
            Discount::STATUS_EXPIRED   => $this->where('discounts.is_active', 1)->where('discounts.ends_at <', $now),
            Discount::STATUS_SCHEDULED => $this->where('discounts.is_active', 1)->where('discounts.starts_at >', $now),
            Discount::STATUS_USED_UP   => $this->where('discounts.is_active', 1)->where('discounts.usage_limit IS NOT NULL', null, false)->where('discounts.used_count >= discounts.usage_limit', null, false),
            Discount::STATUS_ACTIVE    => $this->where('discounts.is_active', 1)
                ->groupStart()->where('discounts.starts_at')->orWhere('discounts.starts_at <=', $now)->groupEnd()
                ->groupStart()->where('discounts.ends_at')->orWhere('discounts.ends_at >=', $now)->groupEnd()
                ->groupStart()->where('discounts.usage_limit')->orWhere('discounts.used_count < discounts.usage_limit', null, false)->groupEnd(),
            default => null,
        };
    }
}
