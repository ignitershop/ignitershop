<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class FieldAriaTest extends CIUnitTestCase
{
    public function testAPlainFieldGetsNoAttributes(): void
    {
        $this->assertSame('', field_aria('field-name'));
    }

    public function testAHintDescribesTheField(): void
    {
        $this->assertSame(' aria-describedby="field-name-hint"', field_aria('field-name', true));
    }

    public function testAnErrorDescribesTheFieldAndMarksItInvalid(): void
    {
        $this->assertSame(' aria-describedby="field-name-error" aria-invalid="true"', field_aria('field-name', false, true));
        $this->assertSame(' aria-describedby="field-name-hint field-name-error" aria-invalid="true"', field_aria('field-name', true, true));
    }

    public function testTheIdIsEscaped(): void
    {
        $this->assertStringNotContainsString('"x', field_aria('a"x', true));
    }

    public function testTheAdminInputPartialLinksItsHintAndError(): void
    {
        $html = view('IgniterShop\Catalog\Views\Admin\partials\input', [
            'name'   => 'variant.sku',
            'label'  => 'SKU',
            'value'  => '',
            'errors' => ['variant.sku' => 'The SKU is taken.'],
            'hint'   => 'Unique code',
        ], ['saveData' => false]);

        $this->assertStringContainsString('aria-describedby="field-variant-sku-hint field-variant-sku-error" aria-invalid="true"', $html);
        $this->assertStringContainsString('id="field-variant-sku-hint"', $html);
        $this->assertStringContainsString('id="field-variant-sku-error"', $html);
    }

    public function testTheAdminInputPartialWithoutHintOrErrorStaysPlain(): void
    {
        $html = view('IgniterShop\Catalog\Views\Admin\partials\input', [
            'name'   => 'variant.sku',
            'label'  => 'SKU',
            'value'  => 'ABC',
            'errors' => [],
        ], ['saveData' => false]);

        $this->assertStringNotContainsString('aria-describedby', $html);
        $this->assertStringNotContainsString('aria-invalid', $html);
    }
}
