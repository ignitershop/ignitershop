<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AdminPaginationTest extends CIUnitTestCase
{
    public function testNothingForOnePage(): void
    {
        $this->assertStringNotContainsString('data-pagination', $this->render(1, 1, null));
    }

    public function testFirstPageHasNoPreviousLink(): void
    {
        $html = $this->render(1, 3, null);

        $this->assertStringContainsString(lang('App.admin.pagination.page', [1, 3]), $html);
        $this->assertStringNotContainsString('href="/list?page=0"', $html);
        $this->assertStringContainsString('href="/list?page=2"', $html);
        $this->assertStringNotContainsString('hx-get', $html);
    }

    public function testMiddlePageWithHtmxTarget(): void
    {
        $html = $this->render(2, 3, '#things-table');

        $this->assertStringContainsString('href="/list?page=1"', $html);
        $this->assertStringContainsString('hx-get="/list?page=3" hx-target="#things-table" hx-push-url="true"', $html);
        $this->assertSame(2, substr_count($html, 'hx-get='));
    }

    public function testLastPageHasNoNextLink(): void
    {
        $html = $this->render(3, 3, null);

        $this->assertStringNotContainsString('href="/list?page=4"', $html);
        $this->assertStringContainsString('href="/list?page=2"', $html);
    }

    private function render(int $page, int $pageCount, ?string $target): string
    {
        return html_entity_decode(view('IgniterShop\Core\Views\Layouts\Admin\_pagination', [
            'page'      => $page,
            'pageCount' => $pageCount,
            'pageUrl'   => static fn (int $number): string => '/list?page=' . $number,
            'target'    => $target,
        ], ['saveData' => false]), ENT_QUOTES | ENT_HTML5);
    }
}
