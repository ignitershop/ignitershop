<?php

declare(strict_types=1);

namespace Tests\Database\Inquiries;

use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Inquiries\InquiryFixtures;
use IgniterShop\Testing\Inquiries\SampleInquiryType;

/**
 * The platform registers no request type, so `inquiries.type` has no
 * default: every request is stored with the key of its own type.
 *
 * @internal
 */
final class InquiryTypeColumnTest extends DatabaseTestCase
{
    use InquiryFixtures;

    public function testTheTypeColumnIsRequiredWithoutADefault(): void
    {
        $fields = array_column($this->db->getFieldData('inquiries'), null, 'name');

        $this->assertArrayHasKey('type', $fields);
        $this->assertNull($fields['type']->default);
        $this->assertFalse($fields['type']->nullable);
    }

    public function testARequestIsStoredWithTheKeyOfItsType(): void
    {
        $inquiry = $this->submitRequest(SampleInquiryType::KEY, $this->inquiryInput());

        $this->seeInDatabase('inquiries', ['id' => $inquiry->id, 'type' => SampleInquiryType::KEY]);
    }
}
