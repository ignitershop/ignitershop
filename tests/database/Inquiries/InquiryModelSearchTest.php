<?php

declare(strict_types=1);

namespace Tests\Database\Inquiries;

use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use IgniterShop\Testing\Locales;
use Michalsn\CodeIgniterUuid\Uuid;

/**
 * @internal
 */
final class InquiryModelSearchTest extends DatabaseTestCase
{
    public function testTheDetailsAreSearchedRegardlessOfCase(): void
    {
        $this->db->table('inquiries')->insert([
            'public_id'    => (new Uuid())->ulid()->toBase32(),
            'number'       => 'D2026-0001',
            'type'         => SampleInquiryType::KEY,
            'product_name' => 'Lamp',
            'details'      => '{"note": "Walnut Finish"}',
            'name'         => 'Jana Nováková',
            'email'        => 'jana@example.com',
            'locale'       => Locales::default(),
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);

        foreach (['Walnut Finish', 'walnut finish', 'WALNUT'] as $query) {
            $found = model(InquiryModel::class, false)->search('', $query, 1, 10);

            $this->assertSame(1, $found['total'], $query);
            $this->assertSame(['D2026-0001'], array_map(static fn (Inquiry $inquiry): string => (string) $inquiry->number, $found['inquiries']), $query);
        }

        $this->assertSame(0, model(InquiryModel::class, false)->search('', 'oak', 1, 10)['total']);
    }
}
