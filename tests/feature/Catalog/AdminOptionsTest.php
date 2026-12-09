<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class AdminOptionsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/options');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testAdminCreatesAnOptionAndItsValues(): void
    {
        $admin = $this->admin();

        $result = $this->postAs($admin, 'admin/catalog/options', [
            'code'         => 'size',
            'position'     => '1',
            'translations' => [Locales::default() => ['name' => 'Veľkosť'], Locales::second() => ['name' => 'Size']],
        ]);

        $optionId = (int) $this->grabFromDatabase('options', 'id', ['code' => 'size']);
        $result->assertRedirectTo(url_to('admin-catalog-option-edit', $optionId));
        $this->seeInDatabase('option_translations', ['option_id' => $optionId, 'locale' => Locales::second(), 'name' => 'Size']);

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values', [
            'code'         => 'm',
            'position'     => '0',
            'translations' => [Locales::default() => ['name' => 'M']],
        ])->assertRedirectTo(url_to('admin-catalog-option-edit', $optionId));

        $valueId = (int) $this->grabFromDatabase('option_values', 'id', ['option_id' => $optionId, 'code' => 'm']);
        $this->seeInDatabase('option_value_translations', ['option_value_id' => $valueId, 'locale' => Locales::default(), 'name' => 'M']);

        $list = $this->actingAs($admin)->get('admin/catalog/options');
        $list->assertOK();
        $list->assertSee('Veľkosť');

        $edit = $this->actingAs($admin)->get('admin/catalog/options/' . $optionId);
        $edit->assertOK();
        $edit->assertSee('M');
    }

    public function testAdminRenamesAnOptionAndAValue(): void
    {
        $options  = new OptionService();
        $optionId = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba']]);
        $valueId  = $options->createValue($optionId, ['code' => 'red'], [Locales::default() => ['name' => 'Červená']]);
        $admin    = $this->admin();

        $this->postAs($admin, 'admin/catalog/options/' . $optionId, [
            'code'         => 'colour',
            'position'     => '3',
            'translations' => [Locales::default() => ['name' => 'Farba látky'], Locales::second() => ['name' => 'Colour']],
        ])->assertRedirect();

        $this->seeInDatabase('options', ['id' => $optionId, 'position' => 3]);
        $this->seeInDatabase('option_translations', ['option_id' => $optionId, 'locale' => Locales::default(), 'name' => 'Farba látky']);

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $valueId, [
            'code'         => 'dark-red',
            'position'     => '0',
            'translations' => [Locales::default() => ['name' => 'Tmavočervená']],
        ])->assertRedirect();

        $this->seeInDatabase('option_values', ['id' => $valueId, 'code' => 'dark-red', 'swatch' => null]);

        // A colour swatch only when switched on
        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $valueId, [
            'code'         => 'dark-red',
            'has_swatch'   => '1',
            'swatch'       => '#8B0000',
            'translations' => [Locales::default() => ['name' => 'Tmavočervená']],
        ])->assertRedirect();
        $this->seeInDatabase('option_values', ['id' => $valueId, 'swatch' => '#8b0000']);

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $valueId, [
            'code'         => 'dark-red',
            'swatch'       => '#8b0000',
            'translations' => [Locales::default() => ['name' => 'Tmavočervená']],
        ])->assertRedirect();
        $this->seeInDatabase('option_values', ['id' => $valueId, 'swatch' => null]);

        // Not a colour
        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $valueId, [
            'code'         => 'dark-red',
            'has_swatch'   => '1',
            'swatch'       => 'red;background:url(x)',
            'translations' => [Locales::default() => ['name' => 'Tmavočervená']],
        ])->assertOK();
        $this->seeInDatabase('option_values', ['id' => $valueId, 'swatch' => null]);
    }

    public function testRemovedNamesOfAnOptionAndAValueAreDeleted(): void
    {
        $options  = new OptionService();
        $optionId = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba'], Locales::second() => ['name' => 'Colour']]);
        $valueId  = $options->createValue($optionId, ['code' => 'red'], [Locales::default() => ['name' => 'Červená'], Locales::second() => ['name' => 'Red']]);
        $admin    = $this->admin();

        $this->postAs($admin, 'admin/catalog/options/' . $optionId, [
            'code'                 => 'colour',
            'position'             => '0',
            'translations'         => [Locales::default() => ['name' => 'Farba']],
            'translations_removed' => [Locales::second()],
        ])->assertRedirect();

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $valueId, [
            'code'                 => 'red',
            'position'             => '0',
            'translations'         => [Locales::default() => ['name' => 'Červená']],
            'translations_removed' => [Locales::second()],
        ])->assertRedirect();

        $this->dontSeeInDatabase('option_translations', ['option_id' => $optionId, 'locale' => Locales::second()]);
        $this->dontSeeInDatabase('option_value_translations', ['option_value_id' => $valueId, 'locale' => Locales::second()]);
        $this->seeInDatabase('option_value_translations', ['option_value_id' => $valueId, 'locale' => Locales::default()]);
    }

    public function testInvalidOptionReRendersTheForm(): void
    {
        (new OptionService())->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/options', [
            'code'         => 'size',
            'translations' => [Locales::default() => ['name' => '']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $this->assertSame(1, $this->db->table('options')->where('code', 'size')->countAllResults());
    }

    public function testDuplicateValueCodeIsRefused(): void
    {
        $options  = new OptionService();
        $optionId = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $options->createValue($optionId, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/options/' . $optionId . '/values', [
            'code'         => 'm',
            'translations' => [Locales::default() => ['name' => 'Stredná']],
        ]);

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.optionValues.codeTaken'));
    }

    public function testOptionWithValuesIsNotDeleted(): void
    {
        $options  = new OptionService();
        $optionId = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $options->createValue($optionId, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);

        $result = $this->postAs($this->admin(), 'admin/catalog/options/' . $optionId . '/delete');

        $result->assertRedirectTo(url_to('admin-catalog-option-edit', $optionId));
        $result->assertSessionHas('error', lang('Catalog.admin.options.hasValues'));
        $this->seeInDatabase('options', ['id' => $optionId]);
    }

    public function testValueInUseIsNotDeletedButAFreeOneIs(): void
    {
        $options  = new OptionService();
        $optionId = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $medium   = $options->createValue($optionId, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);
        $large    = $options->createValue($optionId, ['code' => 'l'], [Locales::default() => ['name' => 'L']]);

        $taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Tričko']], ['sku' => 'T-M', 'price_gross' => 100]);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'T-M']);
        $this->db->table('variant_option_values')->insert(['variant_id' => $variantId, 'option_value_id' => $medium]);

        $admin = $this->admin();

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $medium . '/delete')
            ->assertSessionHas('error', lang('Catalog.admin.optionValues.inUse'));
        $this->seeInDatabase('option_values', ['id' => $medium]);

        $this->postAs($admin, 'admin/catalog/options/' . $optionId . '/values/' . $large . '/delete')
            ->assertSessionHas('message', lang('Catalog.admin.optionValues.deleted'));
        $this->dontSeeInDatabase('option_values', ['id' => $large]);
    }
}
