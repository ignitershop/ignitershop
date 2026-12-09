<?php

declare(strict_types=1);

namespace Tests\Database\Inquiries;

use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Inquiries\Libraries\InquirySearchProvider;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use IgniterShop\Testing\Locales;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * @internal
 */
final class InquirySearchProviderTest extends DatabaseTestCase
{
    public function testAnExactNumberFirstThenNameEmailOrProduct(): void
    {
        $longer = $this->inquiry('D2026-00011', 'Peter Malý', 'peter@example.com', 'Crème vase');
        $exact  = $this->inquiry('D2026-0001', 'Jana Nováková', 'jana@example.com', 'Lamp');

        $provider = new InquirySearchProvider();
        $results  = $provider->search('D2026-0001', 5);

        $this->assertSame([$exact, $longer], $this->ids($results));
        $this->assertSame(lang('Inquiries.admin.inquiry', ['D2026-0001']), $results[0]->title);
        $this->assertSame([$longer], $this->ids($provider->search('creme', 5)));
        $this->assertSame([$exact], $this->ids($provider->search('JANA@', 5)));
    }

    private function inquiry(string $number, string $name, string $email, string $product): int
    {
        $this->db->table('inquiries')->insert([
            'public_id'    => (new Uuid())->ulid()->toBase32(),
            'number'       => $number,
            'type'         => SampleInquiryType::KEY,
            'product_name' => $product,
            'details'      => '{"width_mm": 1000, "height_mm": 500, "depth_mm": null}',
            'name'         => $name,
            'email'        => $email,
            'locale'       => Locales::default(),
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);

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
