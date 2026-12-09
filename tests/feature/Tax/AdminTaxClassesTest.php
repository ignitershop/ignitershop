<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Tax\Models\TaxClassModel;
use IgniterShop\Tax\Services\TaxService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Settings\VatModeFixtures;

/**
 * The tax classes screen: 23 / 19 / 5 % since 2025-01-01 from the fixture,
 * "today" pinned to 2026-12-05.
 *
 * @internal
 */
final class AdminTaxClassesTest extends AdminFeatureTestCase
{
    use VatModeFixtures;

    private const string TODAY = '2026-12-05';

    protected $seed = TaxRatesSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow(self::TODAY . ' 12:00:00', 'Europe/Bratislava');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $this->forgetVatMode();

        parent::tearDown();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/tax-classes');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('admin/tax-classes')->assertRedirect();
        $this->actingAs($admin)->get('admin/tax-classes/new')->assertRedirect();
        $this->actingAs($admin)->get('admin/tax-classes/standard')->assertRedirect();

        $this->postAs($admin, 'admin/tax-classes', ['names' => [Locales::default() => 'Knihy'], 'rate' => '10'])->assertRedirect();
        $this->postAs($admin, 'admin/tax-classes/standard/rates', ['rate' => '25', 'valid_from' => '2027-01-01'])->assertRedirect();
        $this->postAs($admin, 'admin/tax-classes/super_reduced/delete')->assertRedirect();
        $this->postAs($admin, 'admin/tax-classes/standard', ['names' => [Locales::default() => 'Iný názov']])->assertRedirect();

        $this->seeNumRecords(3, 'tax_classes', []);
        $this->seeNumRecords(0, 'tax_class_translations', []);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '23.00', 'valid_to' => null]);

        // The sidebar does not offer the screen either.
        $this->actingAs($admin)->get('admin')->assertDontSee((string) route_to('admin-tax-classes'));
    }

    public function testSuperadminSeesTheClassesWithTheirRates(): void
    {
        $this->db->table('tax_classes')->where('code', 'standard')->update(['valid_to' => '2026-12-31']);
        $this->addPeriod('standard', '25.00', '2027-01-01');

        $result = $this->actingAs($this->superadmin())->get('admin/tax-classes');

        $result->assertOK();
        $result->assertSee('<html');
        $result->assertSee(lang('Tax.classes.standard'));
        $result->assertSee(lang('Tax.classes.reduced'));
        $result->assertSee(lang('Tax.admin.percent', ['23']));
        $result->assertSee(lang('Tax.admin.percent', ['19']));
        $result->assertSee(lang('Tax.admin.plannedChange', ['25', format_date('2027-01-01')]));
        $result->assertSee((string) route_to('admin-tax-class', 'super_reduced'));
        // In the sidebar, next to the other settings screens.
        $result->assertSee(lang('Tax.admin.nav'));
        // The fixture seller is no VAT payer, and the screen says so.
        $result->assertSee(lang('Tax.admin.notVatPayer'));

        $this->sellerIsVatPayer();
        $this->actingAs($this->superadmin())->get('admin/tax-classes')->assertDontSee(lang('Tax.admin.notVatPayer'));
    }

    public function testNewClassFormKeepsCodeAndFirstDayCollapsed(): void
    {
        $result = $this->actingAs($this->superadmin())->get('admin/tax-classes/new');

        $result->assertOK();
        $result->assertSee('name="names[' . Locales::default() . ']"');
        $result->assertSee('name="names[' . Locales::second() . ']"');
        $result->assertSee('name="rate"');
        $result->assertSee('<details class="form-advanced">');
        $result->assertSee('name="code"');
        $result->assertSee('name="valid_from"');
        $this->assertStringNotContainsString('<script', $this->mainOf($result->response()->getBody()));
    }

    public function testSuperadminCreatesAClassFromANameAndARate(): void
    {
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes', [
            'names' => [Locales::default() => 'Knihy a časopisy', Locales::second() => 'Books'],
            'rate'  => '5,5',
        ]);

        $result->assertRedirectTo(url_to('admin-tax-class', 'knihy_a_casopisy'));
        $result->assertSessionHas('message', lang('Tax.admin.created'));

        // The rate is stored exactly, the code made from the name, the first day is today.
        $this->seeInDatabase('tax_classes', ['code' => 'knihy_a_casopisy', 'name' => 'Knihy a časopisy', 'rate' => '5.50', 'valid_from' => self::TODAY, 'valid_to' => null]);
        $this->seeInDatabase('tax_class_translations', ['code' => 'knihy_a_casopisy', 'locale' => Locales::default(), 'name' => 'Knihy a časopisy']);
        $this->seeInDatabase('tax_class_translations', ['code' => 'knihy_a_casopisy', 'locale' => Locales::second(), 'name' => 'Books']);
        $this->assertSame('5.50', (new TaxService())->inForce('knihy_a_casopisy')->rate);

        $class = model(TaxClassModel::class, false)->where('code', 'knihy_a_casopisy')->first();
        $this->assertSame('Knihy a časopisy', $class->getLabel(Locales::default()));
        $this->assertSame('Books', $class->getLabel(Locales::second()));

        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.created', 'subject_type' => 'tax_class', 'subject_id' => $class->id]);
        $changes = (array) json_decode((string) $this->grabFromDatabase('audit_logs', 'changes', ['action' => 'tax_class.created', 'subject_id' => $class->id]), true);
        $this->assertSame(['from' => null, 'to' => '5.50'], self::sortedKeys((array) ($changes['rate'] ?? null)));

        // A product can be put into it straight away.
        $this->actingAs($this->superadmin())->get('admin/catalog/products/new')
            ->assertSee(lang('Catalog.admin.products.taxClassOption', ['Knihy a časopisy', $class->rateLabel()]));
    }

    public function testClassMayGetItsOwnCodeAndAnEarlierFirstDay(): void
    {
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes', [
            'names'      => [Locales::default() => 'Nulová sadzba', Locales::second() => ''],
            'rate'       => '0',
            'code'       => 'zero_rated',
            'valid_from' => '2024-01-01',
        ]);

        $result->assertRedirectTo(url_to('admin-tax-class', 'zero_rated'));
        $this->seeInDatabase('tax_classes', ['code' => 'zero_rated', 'rate' => '0.00', 'valid_from' => '2024-01-01', 'valid_to' => null]);
        $this->dontSeeInDatabase('tax_class_translations', ['code' => 'zero_rated', 'locale' => Locales::second()]);

        // English falls back to the name in the default language.
        $class = model(TaxClassModel::class, false)->where('code', 'zero_rated')->first();
        $this->assertSame('Nulová sadzba', $class->getLabel(Locales::second()));
    }

    public function testTwoClassesWithTheSameNameGetDifferentCodes(): void
    {
        $this->postAs($this->superadmin(), 'admin/tax-classes', ['names' => [Locales::default() => 'Knihy'], 'rate' => '10'])->assertRedirectTo(url_to('admin-tax-class', 'knihy'));
        $this->postAs($this->superadmin(), 'admin/tax-classes', ['names' => [Locales::default() => 'Knihy'], 'rate' => '5'])->assertRedirectTo(url_to('admin-tax-class', 'knihy_2'));
        // A name without a letter to start a code with.
        $this->postAs($this->superadmin(), 'admin/tax-classes', ['names' => [Locales::default() => '10 %'], 'rate' => '10'])->assertRedirectTo(url_to('admin-tax-class', 'class_10'));
    }

    /**
     * @param array<string, mixed> $post
     */
    #[DataProvider('provideInvalidClassIsRefused')]
    public function testInvalidClassIsRefused(array $post, string $errorKey, bool $advancedOpen): void
    {
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes', $post);

        $result->assertOK();
        $result->assertSee(lang('Tax.admin.formHasErrors'));
        $result->assertSee(lang($errorKey, [64]));
        $result->assertSee('<details class="form-advanced"' . ($advancedOpen ? ' open>' : '>'));
        $this->seeNumRecords(3, 'tax_classes', []);
        $this->seeNumRecords(0, 'tax_class_translations', []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, bool}>
     */
    public static function provideInvalidClassIsRefused(): iterable
    {
        $names = ['names' => [Locales::default() => 'Knihy', Locales::second() => 'Books']];
        $valid = [...$names, 'rate' => '10'];

        return [
            'no name'                   => [['names' => [Locales::default() => '', Locales::second() => 'Books'], 'rate' => '10'], 'Tax.admin.validation.defaultName', false],
            'name too long'             => [['names' => [Locales::default() => str_repeat('a', 65)], 'rate' => '10'], 'Tax.admin.validation.nameLength', false],
            'no rate'                   => [[...$names, 'rate' => ''], 'Tax.validation.rate', false],
            'rate above 100'            => [[...$names, 'rate' => '100,01'], 'Tax.validation.rate', false],
            'negative rate'             => [[...$names, 'rate' => '-5'], 'Tax.validation.rate', false],
            'three decimals'            => [[...$names, 'rate' => '5.555'], 'Tax.validation.rate', false],
            'rate that is not a number' => [[...$names, 'rate' => 'dvadsať'], 'Tax.validation.rate', false],
            'code with other signs'     => [[...$valid, 'code' => 'Knihy-1'], 'Tax.validation.code', true],
            'code starting with digit'  => [[...$valid, 'code' => '1knihy'], 'Tax.validation.code', true],
            'code too long'             => [[...$valid, 'code' => str_repeat('a', 33)], 'Tax.validation.code', true],
            'reserved code'             => [[...$valid, 'code' => 'new'], 'Tax.validation.code', true],
            'code already used'         => [[...$valid, 'code' => 'standard'], 'Tax.admin.validation.codeTaken', true],
            'first day in the future'   => [[...$valid, 'valid_from' => '2027-01-01'], 'Tax.admin.validation.firstInFuture', true],
            'first day not a date'      => [[...$valid, 'valid_from' => '2026-02-30'], 'Tax.admin.validation.date', true],
        ];
    }

    public function testClassPageShowsRatesNamesAndTheChangeForm(): void
    {
        $result = $this->actingAs($this->superadmin())->get('admin/tax-classes/standard');

        $result->assertOK();
        $result->assertSee('<html');
        $result->assertSee('id="tax-class-rates"');
        $result->assertSee(lang('Tax.admin.status.current'));
        $result->assertSee(format_date('2025-01-01'));
        $result->assertSee('hx-post="' . url_to('admin-tax-class-rate-new', 'standard') . '"');
        $result->assertSee('hx-target="#tax-class-rates"');
        // The seeded names, per language, ready to be changed.
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('name="names[' . Locales::default() . ']" value="' . esc(lang('Tax.classes.standard', [], Locales::default()), 'attr') . '"', $body);
        $this->assertStringContainsString('name="names[' . Locales::second() . ']" value="' . esc(lang('Tax.classes.standard', [], Locales::second()), 'attr') . '"', $body);
        // `standard` is never deleted.
        $result->assertSee(lang('Tax.admin.validation.standard'));
        $result->assertDontSee((string) route_to('admin-tax-class-delete', 'standard'));
    }

    public function testUnknownClassIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->superadmin())->get('admin/tax-classes/nothing');
    }

    public function testRateChangeFromAFutureDayClosesThePeriodAndOpensANewOne(): void
    {
        $oldId = $this->periodId('standard', '2025-01-01');

        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates', ['rate' => '25', 'valid_from' => '2027-01-01']);

        $result->assertRedirectTo(url_to('admin-tax-class', 'standard'));
        $result->assertSessionHas('message', lang('Tax.admin.rateChanged'));

        // History is closed, not edited.
        $this->seeInDatabase('tax_classes', ['id' => $oldId, 'code' => 'standard', 'rate' => '23.00', 'valid_from' => '2025-01-01', 'valid_to' => '2026-12-31']);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'name' => 'Tax.classes.standard', 'rate' => '25.00', 'valid_from' => '2027-01-01', 'valid_to' => null]);
        $this->seeNumRecords(2, 'tax_classes', ['code' => 'standard']);

        $tax = new TaxService();
        $this->assertSame('23.00', $tax->inForce('standard')->rate);
        $this->assertSame('23.00', $tax->inForce('standard', '2026-12-31')->rate);
        $this->assertSame('25.00', $tax->inForce('standard', '2027-01-01')->rate);
        // A product keeps pointing at the old row and pays the rate of the day.
        $this->assertSame('25.00', $tax->rateFor($oldId, '2027-03-01'));

        // Both rows are in the audit log.
        $newId = $this->periodId('standard', '2027-01-01');
        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.updated', 'subject_type' => 'tax_class', 'subject_id' => $oldId]);
        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.created', 'subject_type' => 'tax_class', 'subject_id' => $newId]);
        $changes = (array) json_decode((string) $this->grabFromDatabase('audit_logs', 'changes', ['action' => 'tax_class.updated', 'subject_id' => $oldId]), true);
        $this->assertSame(['from' => null, 'to' => '2026-12-31'], self::sortedKeys((array) ($changes['valid_to'] ?? null)));

        $page = $this->actingAs($this->superadmin())->get('admin/tax-classes/standard');
        $page->assertSee(lang('Tax.admin.status.planned'));
        $page->assertSee('hx-post="' . url_to('admin-tax-class-rate', 'standard', $newId) . '"');

        // The product form still offers the class once, with today's rate.
        $form = $this->actingAs($this->superadmin())->get('admin/catalog/products/new');
        $form->assertSee('<option value="' . $oldId . '" selected>');
        $form->assertDontSee('<option value="' . $newId . '"');
    }

    public function testRateChangeFromTodayAppliesAtOnce(): void
    {
        $this->postAs($this->superadmin(), 'admin/tax-classes/reduced/rates', ['rate' => '18.5', 'valid_from' => self::TODAY])->assertRedirect();

        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '19.00', 'valid_to' => '2026-12-04']);
        $this->seeInDatabase('tax_classes', ['code' => 'reduced', 'rate' => '18.50', 'valid_from' => self::TODAY, 'valid_to' => null]);
        $this->assertSame('18.50', (new TaxService())->inForce('reduced')->rate);
    }

    public function testHtmxRateChangeAnswersWithTheRatesCardOnly(): void
    {
        $this->withHeaders(['HX-Request' => 'true']);
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates', ['rate' => '25', 'valid_from' => '2027-01-01']);

        $result->assertOK();
        $body = (string) $result->response()->getBody();
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('<div class="card mb-3" id="tax-class-rates">', $body);
        $this->assertStringNotContainsString('name="names[', $body);
        $result->assertSee(lang('Tax.admin.status.planned'));
        $result->assertSee(format_date('2026-12-31'));
        // The toast and the fresh CSRF token for the other forms of the page.
        $result->assertSee('hx-swap-oob="beforeend:#admin-toasts"');
        $result->assertSee(lang('Tax.admin.rateChanged'));
        $result->assertSee('hx-swap-oob="outerHTML:input[name=');
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '25.00', 'valid_from' => '2027-01-01']);
    }

    public function testHtmxRateChangeWithAnErrorKeepsWhatWasTyped(): void
    {
        $this->withHeaders(['HX-Request' => 'true']);
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates', ['rate' => '125', 'valid_from' => '2027-01-01']);

        $result->assertOK();
        $this->assertStringNotContainsString('<html', (string) $result->response()->getBody());
        $result->assertSee('id="tax-class-rates"');
        $result->assertSee(lang('Tax.validation.rate'));
        $result->assertSee('value="125"');
        $result->assertSee('value="2027-01-01"');
        $this->seeNumRecords(1, 'tax_classes', ['code' => 'standard']);
    }

    /**
     * @param array{rate: string, valid_from: string} $post
     */
    #[DataProvider('provideRateChangeIsRefusedAndNothingIsWritten')]
    public function testRateChangeIsRefusedAndNothingIsWritten(array $post, string $errorKey): void
    {
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates', $post);

        // Without htmx: the whole page again, with the error.
        $result->assertOK();
        $result->assertSee('<html');
        $result->assertSee(lang($errorKey));
        $this->seeNumRecords(1, 'tax_classes', ['code' => 'standard']);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '23.00', 'valid_to' => null]);
        $this->dontSeeInDatabase('audit_logs', ['subject_type' => 'tax_class']);
    }

    /**
     * @return iterable<string, array{array{rate: string, valid_from: string}, string}>
     */
    public static function provideRateChangeIsRefusedAndNothingIsWritten(): iterable
    {
        return [
            'a day in the past'      => [['rate' => '25', 'valid_from' => '2026-12-04'], 'Tax.admin.validation.past'],
            'rewriting last year'    => [['rate' => '25', 'valid_from' => '2025-06-01'], 'Tax.admin.validation.past'],
            'the rate in force'      => [['rate' => '23', 'valid_from' => '2027-01-01'], 'Tax.admin.validation.sameRate'],
            'rate above 100'         => [['rate' => '101', 'valid_from' => '2027-01-01'], 'Tax.validation.rate'],
            'rate with a float tail' => [['rate' => '19.999', 'valid_from' => '2027-01-01'], 'Tax.validation.rate'],
            'no rate'                => [['rate' => '', 'valid_from' => '2027-01-01'], 'Tax.validation.rate'],
            'no day'                 => [['rate' => '25', 'valid_from' => ''], 'Tax.admin.validation.date'],
            'a day that is none'     => [['rate' => '25', 'valid_from' => '01.01.2027'], 'Tax.admin.validation.date'],
        ];
    }

    public function testTwoRatesCannotStartOnTheSameDay(): void
    {
        $superadmin = $this->superadmin();

        $this->postAs($superadmin, 'admin/tax-classes/standard/rates', ['rate' => '25', 'valid_from' => '2027-01-01'])->assertRedirect();
        $again = $this->postAs($superadmin, 'admin/tax-classes/standard/rates', ['rate' => '26', 'valid_from' => '2027-01-01']);

        $again->assertOK();
        $again->assertSee(lang('Tax.admin.validation.takenUpcoming'));
        $this->seeNumRecords(2, 'tax_classes', ['code' => 'standard']);
        $this->dontSeeInDatabase('tax_classes', ['rate' => '26.00']);
    }

    public function testPlannedRateIsCorrected(): void
    {
        $oldId = $this->periodId('standard', '2025-01-01');
        $this->db->table('tax_classes')->where('id', $oldId)->update(['valid_to' => '2026-12-31']);
        $plannedId = $this->addPeriod('standard', '25.00', '2027-01-01');

        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates/' . $plannedId, ['rate' => '24', 'valid_from' => '2027-04-01']);

        $result->assertRedirectTo(url_to('admin-tax-class', 'standard'));
        $result->assertSessionHas('message', lang('Tax.admin.rateCorrected'));
        $this->seeInDatabase('tax_classes', ['id' => $plannedId, 'rate' => '24.00', 'valid_from' => '2027-04-01', 'valid_to' => null]);
        $this->seeInDatabase('tax_classes', ['id' => $oldId, 'rate' => '23.00', 'valid_to' => '2027-03-31']);
        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.updated', 'subject_type' => 'tax_class', 'subject_id' => $plannedId]);
        $this->assertSame('23.00', (new TaxService())->inForce('standard', '2027-03-31')->rate);
        $this->assertSame('24.00', (new TaxService())->inForce('standard', '2027-04-01')->rate);
    }

    public function testRateInForceIsNeverCorrectedOrRemoved(): void
    {
        $currentId = $this->periodId('standard', '2025-01-01');
        $this->withHeaders(['HX-Request' => 'true']);

        $corrected = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates/' . $currentId, ['rate' => '10', 'valid_from' => '2027-01-01']);
        $corrected->assertOK();
        $corrected->assertSee(lang('Tax.admin.validation.notUpcoming'));

        $removed = $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates/' . $currentId . '/delete');
        $removed->assertOK();
        $removed->assertSee(lang('Tax.admin.validation.notUpcoming'));

        // A rate of another class is not reachable through this one either.
        $otherId = $this->addPeriod('reduced', '15.00', '2027-01-01');
        $this->postAs($this->superadmin(), 'admin/tax-classes/standard/rates/' . $otherId . '/delete')->assertSee(lang('Tax.admin.validation.notUpcoming'));

        $this->seeInDatabase('tax_classes', ['id' => $currentId, 'rate' => '23.00', 'valid_from' => '2025-01-01', 'valid_to' => null]);
        $this->seeInDatabase('tax_classes', ['id' => $otherId]);
    }

    public function testPlannedRateIsRemovedAndTheRateBeforeGoesOn(): void
    {
        $superadmin = $this->superadmin();
        $this->postAs($superadmin, 'admin/tax-classes/standard/rates', ['rate' => '25', 'valid_from' => '2027-01-01'])->assertRedirect();
        $plannedId = $this->periodId('standard', '2027-01-01');

        $result = $this->postAs($superadmin, 'admin/tax-classes/standard/rates/' . $plannedId . '/delete');

        $result->assertRedirectTo(url_to('admin-tax-class', 'standard'));
        $result->assertSessionHas('message', lang('Tax.admin.rateRemoved'));
        $this->dontSeeInDatabase('tax_classes', ['id' => $plannedId]);
        $this->seeInDatabase('tax_classes', ['code' => 'standard', 'rate' => '23.00', 'valid_to' => null]);
        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.deleted', 'subject_type' => 'tax_class', 'subject_id' => $plannedId]);
        $this->assertSame('23.00', (new TaxService())->inForce('standard', '2027-06-01')->rate);
    }

    public function testClassInUseOrStandardIsNotDeleted(): void
    {
        $superadmin = $this->superadmin();
        $reducedId  = $this->periodId('reduced', '2025-01-01');
        (new ProductService())->create(['tax_class_id' => $reducedId], [Locales::default() => ['name' => 'Kniha']], ['sku' => 'BOOK-1', 'price_gross' => 1000]);

        $used = $this->postAs($superadmin, 'admin/tax-classes/reduced/delete');
        $used->assertRedirectTo(url_to('admin-tax-class', 'reduced'));
        $used->assertSessionHas('error', lang('Tax.admin.validation.inUse', [1]));

        $standard = $this->postAs($superadmin, 'admin/tax-classes/standard/delete');
        $standard->assertRedirectTo(url_to('admin-tax-class', 'standard'));
        $standard->assertSessionHas('error', lang('Tax.admin.validation.standard'));

        $this->seeNumRecords(3, 'tax_classes', []);

        // The page says why instead of offering the button.
        $page = $this->actingAs($superadmin)->get('admin/tax-classes/reduced');
        $page->assertSee(lang('Tax.admin.validation.inUse', [1]));
        $page->assertDontSee((string) route_to('admin-tax-class-delete', 'reduced'));
    }

    public function testUnusedClassIsDeletedWithItsRatesAndNames(): void
    {
        $superadmin = $this->superadmin();
        $id         = $this->periodId('super_reduced', '2025-01-01');
        $this->postAs($superadmin, 'admin/tax-classes/super_reduced', ['names' => [Locales::default() => 'Knihy', Locales::second() => 'Books']])->assertRedirect();
        $this->postAs($superadmin, 'admin/tax-classes/super_reduced/rates', ['rate' => '6', 'valid_from' => '2027-01-01'])->assertRedirect();

        $this->actingAs($superadmin)->get('admin/tax-classes/super_reduced')->assertSee((string) route_to('admin-tax-class-delete', 'super_reduced'));

        $result = $this->postAs($superadmin, 'admin/tax-classes/super_reduced/delete');

        $result->assertRedirectTo(url_to('admin-tax-classes'));
        $result->assertSessionHas('message', lang('Tax.admin.deleted', ['Knihy']));
        $this->dontSeeInDatabase('tax_classes', ['code' => 'super_reduced']);
        $this->dontSeeInDatabase('tax_class_translations', ['code' => 'super_reduced']);
        $this->seeNumRecords(2, 'tax_classes', []);
        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.deleted', 'subject_type' => 'tax_class', 'subject_id' => $id]);
    }

    public function testNamesOfASeededClassAreChangedPerLanguage(): void
    {
        $id = $this->periodId('standard', '2025-01-01');

        // English is sent back as it was shown: it stays a language key.
        $result = $this->postAs($this->superadmin(), 'admin/tax-classes/standard', [
            'names' => [Locales::default() => 'DPH 23 %', Locales::second() => lang('Tax.classes.standard', [], Locales::second())],
        ]);

        $result->assertRedirectTo(url_to('admin-tax-class', 'standard'));
        $result->assertSessionHas('message', lang('Tax.admin.updated'));
        $this->seeInDatabase('tax_class_translations', ['code' => 'standard', 'locale' => Locales::default(), 'name' => 'DPH 23 %']);
        $this->dontSeeInDatabase('tax_class_translations', ['code' => 'standard', 'locale' => Locales::second()]);
        $this->seeInDatabase('tax_classes', ['id' => $id, 'name' => 'Tax.classes.standard']);

        $class = model(TaxClassModel::class, false)->find($id);
        $this->assertSame('DPH 23 %', $class->getLabel(Locales::default()));
        $this->assertSame(lang('Tax.classes.standard', [], Locales::second()), $class->getLabel(Locales::second()));

        $this->seeInDatabase('audit_logs', ['action' => 'tax_class.updated', 'subject_type' => 'tax_class', 'subject_id' => $id]);
        $this->assertStringContainsString('name (' . Locales::default() . ')', (string) $this->grabFromDatabase('audit_logs', 'changes', ['action' => 'tax_class.updated', 'subject_id' => $id]));

        $this->actingAs($this->superadmin())->get('admin/tax-classes')->assertSee('DPH 23 %');

        // Emptied again, the name goes back to the one the class came with.
        $this->postAs($this->superadmin(), 'admin/tax-classes/standard', ['names' => [Locales::default() => lang('Tax.classes.standard', [], Locales::default()), Locales::second() => '']])->assertRedirect();
        $this->seeInDatabase('tax_class_translations', ['code' => 'standard', 'locale' => Locales::default(), 'name' => lang('Tax.classes.standard', [], Locales::default())]);

        $empty = $this->postAs($this->superadmin(), 'admin/tax-classes/standard', ['names' => [Locales::default() => '', Locales::second() => '']]);
        $empty->assertOK();
        $empty->assertSee(lang('Tax.admin.validation.defaultName'));
    }

    public function testDashboardTellsAVatPayerWithOnlyZeroRatesToSetThem(): void
    {
        $superadmin = $this->superadmin();
        $this->sellerIsVatPayer();

        // 23 / 19 / 5 %: nothing to say.
        $this->actingAs($superadmin)->get('admin')->assertDontSee(lang('Tax.notice.title'));

        $this->db->table('tax_classes')->where('id >', 0)->update(['rate' => '0.00']);

        $result = $this->actingAs($superadmin)->get('admin');
        $result->assertOK();
        $result->assertSee(lang('Tax.notice.title'));
        $result->assertSee(lang('Tax.notice.action'));
        $result->assertSee('href="' . url_to('admin-tax-classes') . '"');

        // Staff who cannot change the rates are not told.
        $this->actingAs($this->admin())->get('admin')->assertDontSee(lang('Tax.notice.title'));

        // One real rate is enough.
        $this->postAs($superadmin, 'admin/tax-classes/standard/rates', ['rate' => '20', 'valid_from' => self::TODAY])->assertRedirect();
        $this->actingAs($superadmin)->get('admin')->assertDontSee(lang('Tax.notice.title'));
    }

    public function testDashboardSaysNothingToASellerWhoIsNoVatPayer(): void
    {
        $this->sellerIsVatPayer(false);
        $this->db->table('tax_classes')->where('id >', 0)->update(['rate' => '0.00']);

        $this->actingAs($this->superadmin())->get('admin')->assertDontSee(lang('Tax.notice.title'));
    }

    private function superadmin(): User
    {
        return $this->userInGroup('superadmin');
    }

    private function periodId(string $code, string $validFrom): int
    {
        return (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => $code, 'valid_from' => $validFrom]);
    }

    private function addPeriod(string $code, string $rate, string $validFrom, ?string $validTo = null): int
    {
        $this->db->table('tax_classes')->insert([
            'code'       => $code,
            'name'       => 'Tax.classes.' . $code,
            'rate'       => $rate,
            'valid_from' => $validFrom,
            'valid_to'   => $validTo,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * The page without the layout's own scripts: what the view itself adds.
     */
    private function mainOf(?string $body): string
    {
        $body  = (string) $body;
        $start = strpos($body, 'class="page-header');
        $end   = strrpos($body, '</form>');

        return $start === false || $end === false ? $body : substr($body, $start, $end - $start);
    }
}
