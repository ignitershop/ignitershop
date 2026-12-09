<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AdminEmptyStateTest extends CIUnitTestCase
{
    public function testAnEmptyListOffersToCreateTheFirstOne(): void
    {
        $html = $this->render([
            'icon'   => 'discount',
            'title'  => 'No discounts yet.',
            'action' => ['url' => '/admin/discounts/new', 'label' => 'New discount'],
        ]);

        $this->assertStringContainsString('No discounts yet.', $html);
        $this->assertStringContainsString('href="' . esc('/admin/discounts/new', 'attr') . '"', $html);
        $this->assertStringContainsString('New discount', $html);
        $this->assertStringNotContainsString(lang('App.admin.clearFilters'), $html);
    }

    public function testAFilteredListOffersToClearTheFilters(): void
    {
        $html = $this->render([
            'icon'     => 'discount',
            'title'    => 'No discounts yet.',
            'filtered' => true,
            'clearUrl' => '/admin/discounts',
            'action'   => ['url' => '/admin/discounts/new', 'label' => 'New discount'],
        ]);

        $this->assertStringContainsString(lang('App.admin.noMatches'), $html);
        $this->assertStringContainsString('href="' . esc('/admin/discounts', 'attr') . '"', $html);
        $this->assertStringContainsString(lang('App.admin.clearFilters'), $html);
        $this->assertStringContainsString('No discounts yet.', $html);
        $this->assertStringNotContainsString('New discount', $html);
    }

    public function testDataLeftByAnotherViewIsIgnored(): void
    {
        // Another view saved a form's action URL as `action`
        service('renderer')->setData(['action' => '/admin/discounts/save', 'filtered' => 'yes']);

        $html = $this->render(['icon' => 'discount', 'title' => 'No discounts yet.']);

        $this->assertStringContainsString('No discounts yet.', $html);
        $this->assertStringNotContainsString('/admin/discounts/save', $html);
        $this->assertStringNotContainsString(lang('App.admin.noMatches'), $html);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data): string
    {
        return view('IgniterShop\Core\Views\Layouts\Admin\_empty', $data, ['saveData' => false]);
    }
}
