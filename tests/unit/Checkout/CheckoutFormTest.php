<?php

declare(strict_types=1);

namespace Tests\Unit\Checkout;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Checkout\Libraries\CheckoutForm;
use IgniterShop\Customers\Config\Customers as CustomersConfig;
use Tests\Support\Customers\DigitsBusinessIdFormat;

/**
 * @internal
 */
final class CheckoutFormTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pinned, so a country pack installed next to the platform changes
        // nothing here: Germany gets a made-up format, everything else the
        // generic one.
        $config                     = new CustomersConfig();
        $config->businessIdFormats  = ['DE' => DigitsBusinessIdFormat::class];
        $config->postalCodePatterns = ['DE' => '\d{5}'];
        Factories::injectMock('config', CustomersConfig::class, $config);
    }

    public function testValidInputPasses(): void
    {
        $this->assertSame([], $this->errors([]));
    }

    public function testGivesEveryFieldAPlainMessagePerRule(): void
    {
        $messages = CheckoutForm::messages('billing_zip');

        $this->assertSame(lang('Checkout.messages.zip.required'), $messages['required']);
        $this->assertSame(lang('Checkout.messages.zip.invalid'), $messages['valid_zip']);
        $this->assertSame(lang('Checkout.messages.tooLong'), $messages['max_length']);
        $this->assertSame(lang('Checkout.messages.phone.required'), CheckoutForm::messages('shipping_phone')['required']);
    }

    public function testShowsTheHumanMessageWhenAFieldIsMissing(): void
    {
        $errors = $this->errors(['email' => '']);

        $this->assertSame(lang('Checkout.messages.email.required'), $errors['email']);
    }

    public function testOffersPostalCodePatternsForTheBrowser(): void
    {
        $patterns = CheckoutForm::zipPatterns();

        $this->assertSame(['', 'DE'], array_keys($patterns));
        $this->assertSame('^\d{5}$', $patterns['DE']);
        $this->assertSame(1, preg_match('#' . $patterns['DE'] . '#', '10115'));
        $this->assertSame(0, preg_match('#' . $patterns['DE'] . '#', '1011'));
        $this->assertSame(1, preg_match('#' . $patterns[''] . '#', 'SW1A 1AA'));
    }

    public function testOffersTheBusinessIdFormatsOfTheCountriesForTheBrowser(): void
    {
        $formats = CheckoutForm::businessIds(['DE', 'CZ', 'US', 'JP']);

        // The United States and Japan look like the generic ones under ''.
        $this->assertSame(['', 'DE', 'CZ'], array_keys($formats));
        $this->assertSame(['pattern' => '\d{5}', 'example' => '12345', 'message' => 'Five digits: vat_id'], $formats['DE']['vat_id']);
        $this->assertSame('CZ123456789', $formats['CZ']['vat_id']['example']);
        $this->assertSame(lang('Customers.validation.vat_id_prefixed', ['CZ']), $formats['CZ']['vat_id']['message']);
        $this->assertSame(lang('Customers.validation.company_id'), $formats['']['company_id']['message']);
        $this->assertSame('', $formats['']['vat_id']['example']);
    }

    public function testTheBusinessIdsFollowTheBillingCountry(): void
    {
        $company = ['is_company' => '1', 'company_name' => 'Firma', 'ship_to_billing' => '1'];

        $this->assertSame([], $this->errors([...$company, 'billing_country_code' => 'CZ', 'billing_zip' => '110 00', 'company_id' => '27082440', 'tax_id' => 'CZ27082440', 'vat_id' => 'cz27082440']));
        $this->assertSame([], $this->errors([...$company, 'billing_country_code' => 'AT', 'billing_zip' => '1010', 'company_id' => 'FN 123456a', 'vat_id' => 'ATU12345678']));
        $this->assertSame(
            ['vat_id' => lang('Customers.validation.vat_id_prefixed', ['AT'])],
            $this->errors([...$company, 'billing_country_code' => 'AT', 'billing_zip' => '1010', 'company_id' => 'FN 123456a', 'vat_id' => 'CZ27082440']),
        );
    }

    public function testThePhonePatternAcceptsCommonFormats(): void
    {
        $pattern = '#' . CheckoutForm::PHONE_PATTERN . '#';

        $this->assertSame(1, preg_match($pattern, '+1 202 555 0123'));
        $this->assertSame(1, preg_match($pattern, '202/555-0123'));
        $this->assertSame(0, preg_match($pattern, '12'));
    }

    public function testRequiresTermsWithItsOwnMessage(): void
    {
        $errors = $this->errors(['terms' => '']);

        $this->assertSame(['terms' => lang('Checkout.messages.terms')], $errors);
    }

    public function testUsesTheCustomersRulesForBusinessIdsAndPostalCodes(): void
    {
        $errors = $this->errors([
            'billing_country_code' => 'DE',
            'is_company'           => '1',
            'company_name'         => 'Demo Ltd',
            'company_id'           => '1234',
            'tax_id'               => '12',
            'vat_id'               => 'CZ1234567890',
            'billing_zip'          => '8110',
        ]);

        // The message of an id comes from the country's format, not from the form.
        $this->assertSame('Five digits: company_id', $errors['company_id']);

        $this->assertSame(['billing_zip', 'company_id', 'tax_id', 'vat_id'], $this->sortedKeys($errors));
    }

    public function testCompanyNameAndIdAreRequiredOnlyForACompany(): void
    {
        $this->assertSame(['company_id', 'company_name'], $this->sortedKeys($this->errors(['is_company' => '1'])));
        $this->assertSame([], $this->errors(['company_id' => '']));
    }

    public function testSeparateShippingAddressIsValidated(): void
    {
        $errors = $this->errors(['ship_to_billing' => '', 'shipping_country_code' => 'xx']);

        $this->assertSame(['shipping_city', 'shipping_country_code', 'shipping_name', 'shipping_street', 'shipping_zip'], $this->sortedKeys($errors));
    }

    public function testToDataCopiesBillingWhenShippingIsTheSame(): void
    {
        $input = CheckoutForm::normalise($this->valid());
        $data  = CheckoutForm::toData($input, 'v1', 7, '127.0.0.1', 'en');

        $this->assertSame($data->billingAddress, $data->shippingAddress);
        $this->assertSame('Jana Nováková', $data->billingAddress['name']);
        $this->assertSame(['v1', 7, '127.0.0.1', 'en', true, false], [$data->termsVersion, $data->userId, $data->ipAddress, $data->locale, $data->termsAccepted, $data->marketingConsent]);
        $this->assertNull($data->companyId);
    }

    public function testToDataDropsCompanyDetailsWhenNotACompany(): void
    {
        $input = CheckoutForm::normalise([...$this->valid(), 'company_id' => '12345678', 'company_name' => 'Firma']);
        $data  = CheckoutForm::toData($input, 'v1', null, null, 'sk');

        $this->assertNull($data->companyId);
        $this->assertSame('', $data->billingAddress['company']);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function errors(array $overrides): array
    {
        $input      = CheckoutForm::normalise([...$this->valid(), ...$overrides]);
        $validation = service('validation', null, false);
        $validation->setRules(CheckoutForm::rules($input))->run($input);

        return $validation->getErrors();
    }

    /**
     * @param array<string, string> $errors
     *
     * @return list<string>
     */
    private function sortedKeys(array $errors): array
    {
        $keys = array_keys($errors);
        sort($keys);

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function valid(): array
    {
        return [
            'email'                => 'jana@example.com',
            'phone'                => '+1 202 555 0123',
            'first_name'           => 'Jana',
            'last_name'            => 'Nováková',
            'billing_street'       => 'Main Street 1',
            'billing_city'         => 'Springfield',
            'billing_zip'          => '12345',
            'billing_country_code' => 'sk',
            'ship_to_billing'      => '1',
            'shipping_method_code' => 'courier',
            'payment_method_code'  => 'bank_transfer',
            'terms'                => '1',
        ];
    }
}
