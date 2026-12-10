<?php

declare(strict_types=1);

namespace Tests\Unit\Checkout;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Checkout\Libraries\CheckoutForm;
use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Validation\CustomerRules;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testPostalCodePatternsCompileInTheBrowser(): void
    {
        // Browsers compile the pattern attribute with the `v` flag, where a
        // stray `-` in a character class is a syntax error and the browser
        // drops the pattern. Checked for the pinned patterns and, separately,
        // for the patterns of this installation (country packs included).
        $sets = ['pinned' => CheckoutForm::zipPatterns()];
        Factories::reset('config');
        $sets['installed'] = CheckoutForm::zipPatterns();

        foreach ($sets as $set => $patterns) {
            foreach ($patterns as $country => $pattern) {
                $this->assertNull(self::vFlagError($pattern), sprintf('%s postal code pattern of "%s": %s', $set, $country, $pattern));
            }
        }
    }

    #[DataProvider('provideTheVFlagCheckerRejectsWhatTheBrowserRejects')]
    public function testTheVFlagCheckerRejectsWhatTheBrowserRejects(string $pattern, bool $valid): void
    {
        $this->assertSame($valid, self::vFlagError($pattern) === null, $pattern);
    }

    /**
     * What `new RegExp(pattern, 'v')` says about each pattern.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function provideTheVFlagCheckerRejectsWhatTheBrowserRejects(): iterable
    {
        yield 'digits' => ['^\d{5}$', true];

        yield 'escaped hyphen in a class' => ['^[A-Z0-9 \-]{2,8}$', true];

        yield 'ranges' => ['^[0-9A-HJKMNP-TV-Z]{26}$', true];

        yield 'property escape in a class' => ['^[\p{L}\d]+$', true];

        yield 'escaped slash and parentheses' => ['^\+?[0-9 \(\)\/\-]{6,32}$', true];

        yield 'old fallback, hyphen at the end of a class' => ['^[A-Za-z0-9](?:[A-Za-z0-9 -]{0,8}[A-Za-z0-9])?$', false];

        yield 'hyphen after a range' => ['^[a-z-]$', false];

        yield 'chained range' => ['^[a-b-c]$', false];

        yield 'unescaped parenthesis in a class' => ['^[(]$', false];

        yield 'escaped hyphen outside a class' => ['^\d{5}\-\d{4}$', false];

        yield 'escaped underscore in a class' => ['^[\_]$', false];

        yield 'escaped space in a class' => ['^[\ ]$', false];

        yield 'lone closing bracket' => ['^[ab]]$', false];
    }

    public function testEscapingTheHyphenKeptTheFallbackPostalCodeCheck(): void
    {
        // Both run through PCRE: this guards that the browser pattern and the
        // server accept the same postal codes; the browser syntax is checked
        // by testPostalCodePatternsCompileInTheBrowser.
        $pattern = '#' . CheckoutForm::zipPatterns()[''] . '#';

        foreach (['SW1A 1AA', '1010', 'K1A-0B1', '12345-6789', 'A'] as $zip) {
            $this->assertSame(1, preg_match($pattern, $zip), $zip);
            $this->assertSame(1, preg_match(CustomerRules::ZIP_FALLBACK_PATTERN, $zip), $zip);
        }

        foreach (['', '-1010', '1010-', ' 1010', '12345678901', '<b>1</b>', '10_10'] as $zip) {
            $this->assertSame(0, preg_match($pattern, $zip), $zip);
            $this->assertSame(0, preg_match(CustomerRules::ZIP_FALLBACK_PATTERN, $zip), $zip);
        }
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
     * Why a JavaScript pattern is invalid under the `v` flag the browser
     * compiles the pattern attribute with, or null. Covers what postal code
     * patterns use: escapes, a lone `]`, and character classes with ranges
     * and the characters that must be escaped inside them
     * (`( ) [ ] { } / - \ |` and doubled punctuators). Nested classes and
     * set operations count as errors.
     */
    private static function vFlagError(string $pattern): ?string
    {
        $length = strlen($pattern);
        $i      = 0;

        while ($i < $length) {
            $char = $pattern[$i];

            if ($char === '\\') {
                $escape = self::vFlagEscape($pattern, $i, false);

                if ($escape === null) {
                    return sprintf('invalid escape at offset %d', $i);
                }

                $i += $escape[0];

                continue;
            }

            if ($char === ']') {
                return sprintf('lone "]" at offset %d', $i);
            }

            $i++;

            if ($char !== '[') {
                continue;
            }

            if (($pattern[$i] ?? '') === '^') {
                $i++;
            }

            // Class atoms: true for a single character, false for a class
            // escape such as \d, null for the `-` between them.
            $atoms = [];

            while (true) {
                $char = $pattern[$i] ?? null;

                if ($char === null) {
                    return 'unterminated class';
                }

                if ($char === ']') {
                    $i++;

                    break;
                }

                if ($char === '\\') {
                    $escape = self::vFlagEscape($pattern, $i, true);

                    if ($escape === null) {
                        return sprintf('invalid escape in a class at offset %d', $i);
                    }

                    $atoms[] = $escape[1];
                    $i += $escape[0];

                    continue;
                }

                if (str_contains('()[]{}/|', $char)) {
                    return sprintf('unescaped "%s" at offset %d', $char, $i);
                }

                if (str_contains('&!#$%*+,.:;<=>?@^`~', $char) && ($pattern[$i + 1] ?? '') === $char) {
                    return sprintf('doubled "%s" at offset %d', $char, $i);
                }

                $atoms[] = $char === '-' ? null : true;
                $i++;
            }

            foreach ($atoms as $index => $atom) {
                if ($atom !== null) {
                    continue;
                }

                $before  = $atoms[$index - 1] ?? false;
                $after   = $atoms[$index + 1] ?? false;
                $chained = $index >= 2 && $atoms[$index - 2] === null;

                if (! $before || ! $after || $chained) {
                    return 'unescaped "-" that is not a range';
                }
            }
        }

        return null;
    }

    /**
     * Length of the escape at $offset and whether it stands for a single
     * character (a class escape such as \d does not), or null when the `v`
     * flag rejects it.
     *
     * @return array{int, bool}|null
     */
    private static function vFlagEscape(string $pattern, int $offset, bool $inClass): ?array
    {
        $rest        = substr($pattern, $offset + 1);
        $punctuators = $inClass ? '&-!#%,:;<=>@`~' : '';

        if ($rest !== '' && str_contains('^$\.*+?()[]{}|/' . $punctuators, $rest[0])) {
            return [2, true];
        }

        $forms = [
            '/\A[dDwWsS]/'                             => false,
            '/\A[pP]\{[A-Za-z0-9_=]+\}/'               => false,
            '/\A[nrtfv]/'                              => true,
            '/\A0(?![0-9])/'                           => true,
            '/\Ac[A-Za-z]/'                            => true,
            '/\Ax[0-9A-Fa-f]{2}/'                      => true,
            '/\Au(?:[0-9A-Fa-f]{4}|\{[0-9A-Fa-f]+\})/' => true,
        ];
        $forms += $inClass
            ? ['/\Ab/' => true, '/\Aq\{[^}]*\}/' => false]
            : ['/\A[bB]/' => false, '/\A[1-9][0-9]*/' => false, '/\Ak<[A-Za-z_$][\w$]*>/' => false];

        foreach ($forms as $form => $single) {
            if (preg_match($form, $rest, $match) === 1) {
                return [1 + strlen($match[0]), $single];
            }
        }

        return null;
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
