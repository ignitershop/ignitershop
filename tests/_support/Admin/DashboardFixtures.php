<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use CodeIgniter\I18n\Time;
use IgniterShop\Testing\Locales;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * Order rows with exact times, statuses and totals for the dashboard tests.
 * For classes extending IgniterShop\Testing\DatabaseTestCase.
 */
trait DashboardFixtures
{
    private ?int $dashboardCustomerId = null;

    /**
     * An order row placed at $placedAt (local time, as stored).
     *
     * @param array<string, mixed>                                $fields orders columns to override
     * @param list<array{sku: string, quantity: int, gross: int}> $items
     */
    protected function orderAt(string $placedAt, int $totalGross, array $fields = [], array $items = []): int
    {
        $db  = db_connect();
        $now = Time::now()->toDateTimeString();

        if ($this->dashboardCustomerId === null) {
            $db->table('customers')->insert(['email' => 'dashboard@example.com', 'created_at' => $now, 'updated_at' => $now]);
            $this->dashboardCustomerId = (int) $db->insertID();
        }

        $db->table('orders')->insert([
            'public_id'            => (new Uuid())->ulid()->toBase32(),
            'number'               => (string) random_int(1_000_000_000, 9_999_999_999),
            'customer_id'          => $this->dashboardCustomerId,
            'email'                => 'dashboard@example.com',
            'locale'               => Locales::default(),
            'status'               => 'pending',
            'payment_status'       => 'pending',
            'total_gross'          => $totalGross,
            'total_vat'            => 0,
            'vat_breakdown'        => '[]',
            'billing_address'      => '{"name":"Dashboard Test"}',
            'shipping_method_code' => 'courier',
            'shipping_method_name' => 'Courier',
            'payment_method_code'  => 'bank_transfer',
            'payment_method_name'  => 'Bank transfer',
            'terms_version'        => 'test',
            'terms_accepted_at'    => $placedAt,
            'placed_at'            => $placedAt,
            'created_at'           => $now,
            'updated_at'           => $now,
            ...$fields,
        ]);
        $orderId = (int) $db->insertID();

        foreach ($items as $item) {
            $db->table('order_items')->insert([
                'order_id'         => $orderId,
                'sku'              => $item['sku'],
                'name'             => 'Product ' . $item['sku'],
                'unit_price_gross' => intdiv($item['gross'], max(1, $item['quantity'])),
                'quantity'         => $item['quantity'],
                'vat_rate'         => '23.00',
                'line_total_gross' => $item['gross'],
                'line_vat'         => 0,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
        }

        return $orderId;
    }
}
