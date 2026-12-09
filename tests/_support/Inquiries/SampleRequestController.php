<?php

declare(strict_types=1);

namespace Tests\Support\Inquiries;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Inquiries\Controllers\InquiryController;
use IgniterShop\Testing\Inquiries\SampleInquiryType;

/**
 * The request form controller a package would write for its type, for
 * SampleInquiryType: InquiryPagesTest routes to it (`sample-request`,
 * `sample-request-sent`) to test the shared submission and confirmation.
 */
final class SampleRequestController extends InquiryController
{
    public function form(): string
    {
        return 'sample request form';
    }

    public function submit(): RedirectResponse
    {
        return $this->submitRequest(SampleInquiryType::KEY, url_to('sample-request'), 'sample-request-sent');
    }
}
