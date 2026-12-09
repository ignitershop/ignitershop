<?php

declare(strict_types=1);

namespace Tests\Database\Customers;

use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Customers\Libraries\CustomerSearchProvider;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class CustomerSearchProviderTest extends DatabaseTestCase
{
    public function testFindsByNameEmailCompanyAndCompanyId(): void
    {
        $jana  = $this->customer(['email' => 'jana@example.com', 'first_name' => 'Jana', 'last_name' => 'Nováková']);
        $firma = $this->customer(['email' => 'office@demo.test', 'company_name' => 'Demo Goods Ltd', 'company_id' => '12345678']);

        $provider = new CustomerSearchProvider();

        $this->assertSame([$jana], $this->ids($provider->search('jana novakova', 5)));
        $this->assertSame([$jana], $this->ids($provider->search('JANA@EXAMPLE', 5)));
        $this->assertSame([$firma], $this->ids($provider->search('demo goods', 5)));
        $this->assertSame([$firma], $this->ids($provider->search('1234', 5)));

        $results = $provider->search('12345678', 5);
        $this->assertSame('office@demo.test', $results[0]->title);
        $this->assertStringContainsString('Demo Goods Ltd (12345678)', $results[0]->subtitle);
        $this->assertSame('building', $results[0]->icon);
    }

    public function testAnExactEmailComesFirstAndDeletedCustomersAreLeftOut(): void
    {
        $longer = $this->customer(['email' => 'jan@example.com.test']);
        $exact  = $this->customer(['email' => 'jan@example.com']);
        $this->customer(['email' => 'jan@example.community', 'deleted_at' => date('Y-m-d H:i:s')]);

        $this->assertSame([$exact, $longer], $this->ids((new CustomerSearchProvider())->search('jan@example.com', 5)));
    }

    /**
     * @param array<string, string> $fields
     */
    private function customer(array $fields): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('customers')->insert([...$fields, 'created_at' => $now, 'updated_at' => $now]);

        return (int) $this->db->insertID();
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
