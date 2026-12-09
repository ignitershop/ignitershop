<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Orders\Libraries\OrderSearchProvider;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * @internal
 */
final class OrderSearchProviderTest extends DatabaseTestCase
{
    use OrderFixtures;

    public function testAnExactNumberComesFirst(): void
    {
        $exact  = $this->order('2026000012', 'jana@example.com', 'Jana', 'Nováková');
        $prefix = $this->order('20260000123', 'peter@example.com', 'Peter', 'Malý');

        $results = (new OrderSearchProvider())->search('2026000012', 5);

        $this->assertSame([$exact, $prefix], $this->ids($results));
        $this->assertSame(lang('Orders.admin.order', ['2026000012']), $results[0]->title);
        $this->assertStringContainsString('Jana Nováková', $results[0]->subtitle);
        $this->assertSame(lang('Orders.admin.nav'), $results[0]->group);
    }

    public function testFindsByEmailAndEveryWordOfTheName(): void
    {
        $jana = $this->order('2026000001', 'jana@example.com', 'Jana', 'Nováková');
        $this->order('2026000002', 'peter@example.com', 'Peter', 'Novák');

        $this->assertSame([$jana], $this->ids((new OrderSearchProvider())->search('JANA@example', 5)));
        $this->assertSame([$jana], $this->ids((new OrderSearchProvider())->search('jana novak', 5)));
    }

    public function testLikeWildcardsAreLiteralAndTheLimitHolds(): void
    {
        $this->order('2026000001', 'a@example.com', 'Anna', 'Krátka');
        $this->order('2026000002', 'b@example.com', 'Anna', 'Dlhá');

        $this->assertSame([], (new OrderSearchProvider())->search('%%', 5));
        $this->assertCount(1, (new OrderSearchProvider())->search('anna', 1));
    }

    private function order(string $number, string $email, string $firstName, string $lastName): int
    {
        $id         = $this->insertOrderRow($email);
        $customerId = (int) $this->grabFromDatabase('orders', 'customer_id', ['id' => $id]);

        $this->db->table('orders')->where('id', $id)->update(['number' => $number]);
        $this->db->table('customers')->where('id', $customerId)->update(['first_name' => $firstName, 'last_name' => $lastName]);

        return $id;
    }

    /**
     * @param list<AdminSearchResult> $results
     *
     * @return list<int>
     */
    private function ids(array $results): array
    {
        return array_map(static fn (AdminSearchResult $result): int => (int) basename($result->url), $results);
    }
}
