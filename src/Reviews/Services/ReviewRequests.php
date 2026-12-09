<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;

/**
 * Which orders get a review request: sent (shipped or completed) between
 * requestDelayDays and requestMaxAgeDays ago, never asked before, and, with
 * requireMarketingConsent, of a customer who consented and was not erased.
 * claim() records the request first, so an order is asked only once even
 * when two runs overlap.
 *
 * @internal
 */
final readonly class ReviewRequests
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private ReviewsConfig $config;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?ReviewsConfig $config = null, ?BaseConnection $db = null)
    {
        $this->config = $config ?? ReviewsConfig::current();
        $this->db     = $db ?? db_connect();
    }

    /**
     * Ids of the orders to ask now, oldest first.
     *
     * @return list<int>
     */
    public function candidates(): array
    {
        $now    = Time::now();
        $newest = $now->subDays(max(0, $this->config->requestDelayDays))->toDateTimeString();
        $oldest = $now->subDays(max(1, $this->config->requestMaxAgeDays))->toDateTimeString();
        $sent   = [Status::Shipped->value, Status::Completed->value];

        $builder = $this->db->table('orders o')
            ->select('o.id')
            ->join('order_status_history h', 'h.order_id = o.id')
            ->join('customers c', 'c.id = o.customer_id')
            ->join('review_requests r', 'r.order_id = o.id', 'left')
            ->whereIn('o.status', $sent)
            ->where('h.field', 'status')
            ->whereIn('h.to_status', $sent)
            ->where('r.id')
            ->where('c.anonymised_at')
            ->groupBy('o.id')
            ->having('MIN(h.created_at) <=', $newest)
            ->having('MIN(h.created_at) >=', $oldest)
            ->orderBy('MIN(h.created_at)', 'ASC', false)
            ->limit(max(1, $this->config->requestBatch));

        if ($this->config->requireMarketingConsent) {
            $builder->where('c.marketing_consent_at IS NOT NULL', null, false);
        }

        return array_map(intval(...), array_column($builder->get()->getResultArray(), 'id'));
    }

    /**
     * Records the request; false when another run already did.
     */
    public function claim(int $orderId): bool
    {
        $this->db->table('review_requests')->ignore(true)->insert([
            'order_id'   => $orderId,
            'created_at' => Time::now()->toDateTimeString(),
        ]);

        return $this->db->affectedRows() === 1;
    }
}
