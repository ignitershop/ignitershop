<?php

declare(strict_types=1);

namespace Tests\Database\Returns;

use IgniterShop\Returns\Libraries\ReturnsSearchProvider;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * @internal
 */
final class ReturnsSearchProviderTest extends DatabaseTestCase
{
    use OrderFixtures;

    public function testComplaintsByNumberAndWithdrawalsByOrderNumberInTwoGroups(): void
    {
        $orderId = $this->insertOrderRow('jana@example.com');
        $this->db->table('orders')->where('id', $orderId)->update(['number' => '2026000777']);
        $now = date('Y-m-d H:i:s');

        $customer = ['name' => 'Jana Nováková', 'email' => 'jana@example.com', 'locale' => Locales::default(), 'submitted_at' => $now, 'order_id' => $orderId];

        $this->db->table('complaints')->insert([
            ...$customer,
            'public_id'          => (new Uuid())->ulid()->toBase32(),
            'number'             => 'R2026-0007',
            'sku'                => 'MUG-1',
            'item_name'          => 'Ceramic mug',
            'description'        => 'Prasknutá',
            'desired_resolution' => 'repair',
            'due_at'             => $now,
        ]);
        $complaintId = (int) $this->db->insertID();
        $this->db->table('withdrawals')->insert([
            ...$customer,
            'public_id' => (new Uuid())->ulid()->toBase32(),
            'items'     => '[]',
        ]);
        $withdrawalId = (int) $this->db->insertID();

        $provider = new ReturnsSearchProvider();

        $complaints = $provider->search('R2026-0007', 5);
        $this->assertCount(1, $complaints);
        $this->assertSame(lang('Returns.admin.complaints'), $complaints[0]->group);
        $this->assertStringEndsWith('/complaints/' . $complaintId, $complaints[0]->url);

        $withdrawals = $provider->search('2026000777', 5);
        $this->assertCount(1, $withdrawals);
        $this->assertSame(lang('Returns.admin.withdrawals'), $withdrawals[0]->group);
        $this->assertSame(lang('Returns.admin.withdrawal', ['2026000777']), $withdrawals[0]->title);
        $this->assertStringEndsWith('/withdrawals/' . $withdrawalId, $withdrawals[0]->url);

        $this->assertSame(
            [lang('Returns.admin.complaints'), lang('Returns.admin.withdrawals')],
            array_map(static fn ($result): string => $result->group, $provider->search('Nováková', 5)),
        );
    }
}
