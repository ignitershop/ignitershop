<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Inquiries;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Models\InquiryModel;
use IgniterShop\Inquiries\Services\InquiryRequests;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Testing\Locales;

/**
 * Requests in a given state: sent, quoted, with a moved validity. For
 * classes extending IgniterShop\Testing\DatabaseTestCase; an add-on with its
 * own request type sends it with submitRequest() and quotes it with
 * quoteInquiry().
 *
 * The platform registers no request type, so every test using the trait
 * gets SampleInquiryType registered (setUpInquiryFixtures(), called by
 * CIUnitTestCase); submitInquiry() and quotedInquiry() send one of it.
 */
trait InquiryFixtures
{
    /**
     * Registers SampleInquiryType next to the types of the installed
     * packages, and turns off the request budgets (anonymousPerHour,
     * anonymousPerDay, perEmailPerDay), so a test may send many requests
     * from one address; a test of the budgets sets them again.
     */
    protected function setUpInquiryFixtures(): void
    {
        $config = config(InquiriesConfig::class);

        if (! in_array(SampleInquiryType::class, $config->types, true)) {
            $config->types[] = SampleInquiryType::class;
        }

        $config->anonymousPerHour = null;
        $config->anonymousPerDay  = null;
        $config->perEmailPerDay   = null;

        Services::resetSingle('inquiryTypes');
    }

    protected function tearDownInquiryFixtures(): void
    {
        Services::resetSingle('inquiryTypes');
    }

    /**
     * Sends a request of any registered type with the shared contact
     * fields filled in; $input adds the type's fields and overrides any.
     *
     * @param array<string, mixed> $input
     * @param list<string>         $photos readable image files
     */
    protected function submitRequest(string $type, array $input, array $photos = [], ?InquiryRequests $requests = null): Inquiry
    {
        return ($requests ?? new InquiryRequests())->submit($type, array_merge([
            'quantity' => '1',
            'name'     => 'Jane Doe',
            'email'    => 'jane@example.com',
            'phone'    => '',
        ], $input), $photos, null, '203.0.113.7', Locales::default());
    }

    /**
     * Valid input of a general SampleInquiryType request; override any
     * field.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function inquiryInput(array $overrides = []): array
    {
        return array_merge([
            'size'     => '120 × 80 cm',
            'quantity' => '2',
            'note'     => 'A glazed ceramic vase in deep blue, about 30 cm tall.',
            'name'     => 'Jana Nováková',
            'email'    => 'Jana@Example.com',
            'phone'    => '+1 202 555 0123',
        ], $overrides);
    }

    /**
     * A general SampleInquiryType request.
     *
     * @param array<string, mixed> $overrides
     */
    protected function submitInquiry(array $overrides = [], ?InquiryRequests $requests = null): Inquiry
    {
        return ($requests ?? new InquiryRequests())->submit(SampleInquiryType::KEY, $this->inquiryInput($overrides), [], null, '203.0.113.7', Locales::default());
    }

    /**
     * Valid quote input; override any field.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function quoteInput(array $overrides = []): array
    {
        return array_merge([
            'price'           => '249,90',
            'tax_class_id'    => (string) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']),
            'production_days' => '15',
            'valid_until'     => Time::today()->addDays(14)->toDateString(),
            'quote_message'   => 'Dub, olej, hrany zaoblené.',
        ], $overrides);
    }

    /**
     * Sends the seller's quote on a request of any type.
     *
     * @param array<string, mixed> $quote
     */
    protected function quoteInquiry(Inquiry $inquiry, array $quote = [], ?InquiryService $service = null): Inquiry
    {
        return ($service ?? new InquiryService())->quote($inquiry, $this->quoteInput($quote), null);
    }

    /**
     * A general SampleInquiryType request with a quote sent.
     *
     * @param array<string, mixed> $quote
     */
    protected function quotedInquiry(array $quote = [], ?InquiryService $service = null): Inquiry
    {
        return $this->quoteInquiry($this->submitInquiry(), $quote, $service);
    }

    /**
     * Moves the quote's last valid day (writes the row directly).
     */
    protected function setValidUntil(Inquiry $inquiry, string $date): Inquiry
    {
        db_connect()->table('inquiries')->where('id', $inquiry->id)->update(['valid_until' => $date]);

        return $this->reloadInquiry($inquiry);
    }

    protected function reloadInquiry(Inquiry $inquiry): Inquiry
    {
        $fresh = model(InquiryModel::class, false)->find($inquiry->id);
        assert($fresh instanceof Inquiry);

        return $fresh;
    }
}
