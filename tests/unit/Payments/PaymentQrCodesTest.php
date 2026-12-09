<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Payments\Data\PaymentQrRequest;
use IgniterShop\Payments\Libraries\PaymentQrCodes;
use IgniterShop\Payments\Libraries\QrImage;
use InvalidArgumentException;
use ReflectionClass;
use stdClass;
use Tests\Support\Payments\FakePaymentQrProvider;
use Tests\Support\Payments\SecondPaymentQrProvider;

/**
 * @internal
 */
final class PaymentQrCodesTest extends CIUnitTestCase
{
    public function testThePlatformShipsNoProvider(): void
    {
        // The class default, before any Registrar of a country pack adds to it.
        $this->assertSame([], (new ReflectionClass(Payments::class))->getDefaultProperties()['qrProviders']);
    }

    public function testNoProviderMeansNoQr(): void
    {
        $this->assertNotInstanceOf(PaymentQr::class, (new PaymentQrCodes([]))->for($this->request(), 'en'));
    }

    public function testTheProviderWritesThePayloadAndItsTexts(): void
    {
        $qr = (new PaymentQrCodes([FakePaymentQrProvider::class]))->for($this->request(), 'sk');

        $this->assertInstanceOf(PaymentQr::class, $qr);
        $this->assertSame('FAKEQR|DE89370400440532013000|DEMODEFF|2490|EUR|2026000123|Demo Ltd|Order 2026000123', $qr->payload);
        $this->assertSame('Fake payment QR label (sk)', $qr->label);
        $this->assertSame('Scan the fake payment QR (sk)', $qr->caption);
        $this->assertSame(FakePaymentQrProvider::class, $qr->provider);
    }

    public function testTheFirstProviderThatSupportsThePaymentWins(): void
    {
        $codes = new PaymentQrCodes([FakePaymentQrProvider::class, new SecondPaymentQrProvider()]);

        $this->assertSame(FakePaymentQrProvider::class, $codes->for($this->request(), 'en')?->provider);

        $other = $codes->for($this->request(FakePaymentQrProvider::UNSUPPORTED_CURRENCY), 'en');
        $this->assertSame(SecondPaymentQrProvider::class, $other?->provider);
        $this->assertSame('SECOND|DE89370400440532013000|2490|XTS', $other->payload);

        $this->assertNotInstanceOf(
            PaymentQr::class,
            (new PaymentQrCodes([FakePaymentQrProvider::class]))->for($this->request(FakePaymentQrProvider::UNSUPPORTED_CURRENCY), 'en'),
        );
    }

    public function testProvidersComeFromTheConfigByDefault(): void
    {
        config(Payments::class)->qrProviders = [];
        $without                             = (new PaymentQrCodes())->for($this->request(), 'en');
        $this->assertNotInstanceOf(PaymentQr::class, $without);

        config(Payments::class)->qrProviders = [SecondPaymentQrProvider::class];
        $with                                = (new PaymentQrCodes())->for($this->request(), 'en');
        $this->assertSame(SecondPaymentQrProvider::class, $with?->provider);
    }

    public function testAPaymentThatCannotBePaidHasNoQr(): void
    {
        $codes = new PaymentQrCodes([new SecondPaymentQrProvider()]);

        $this->assertNotInstanceOf(PaymentQr::class, $codes->for(new PaymentQrRequest('', 2490, 'EUR'), 'en'));
        $this->assertNotInstanceOf(PaymentQr::class, $codes->for(new PaymentQrRequest('DE89370400440532013000', 0, 'EUR'), 'en'));
        $this->assertNotInstanceOf(PaymentQr::class, $codes->for(new PaymentQrRequest('DE89370400440532013000', 2490, ''), 'en'));
    }

    public function testAClassThatIsNotAProviderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PaymentQrCodes([stdClass::class]);
    }

    public function testTheRequestNormalisesTheAccount(): void
    {
        $request = new PaymentQrRequest(' de89-3704 0044 0532 0130 00 ', 100, ' eur ', 'demo deff');

        $this->assertSame('DE89370400440532013000', $request->iban);
        $this->assertSame('DEMODEFF', $request->bic);
        $this->assertSame('EUR', $request->currency);
        $this->assertSame('DE', $request->ibanCountry());
        $this->assertTrue($request->isPayable());
        $this->assertSame('', (new PaymentQrRequest('1234', 100, 'EUR'))->ibanCountry());
    }

    public function testTheRequestIsBuiltFromBankTransferDetails(): void
    {
        $request = PaymentQrRequest::fromDetails([
            'beneficiary'  => 'Demo Ltd',
            'iban'         => 'DE89 3704 0044 0532 0130 00',
            'bic'          => 'DEMODEFF',
            'reference'    => '2026000123',
            'amount_gross' => 2490,
            'due_days'     => 7,
        ], 'EUR', 'Order 2026000123');

        $this->assertSame(get_object_vars($this->request()), get_object_vars($request));

        // Cash on delivery keeps an amount but no account; a text amount is not trusted.
        $this->assertFalse(PaymentQrRequest::fromDetails(['amount_gross' => 1640], 'EUR')->isPayable());
        $this->assertFalse(PaymentQrRequest::fromDetails(['iban' => 'DE89370400440532013000', 'amount_gross' => '2490'], 'EUR')->isPayable());
    }

    public function testTheSvgNeedsNoStyleAttribute(): void
    {
        $svg = (new PaymentQr('FAKEQR|payload', 'QR "kód"', 'Caption', FakePaymentQrProvider::class))->svg('size-44');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsStringIgnoringCase('style', $svg);
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertDoesNotMatchRegularExpression('/^<svg[^>]*\swidth=/', $svg);
        $this->assertStringContainsString('role="img"', $svg);
        $this->assertStringContainsString('aria-label="QR &quot;', $svg);
        $this->assertStringContainsString('QR "kód"', html_entity_decode($svg));
        $this->assertStringContainsString('class="size-44"', $svg);
        $this->assertStringContainsString('<path', $svg);
    }

    public function testThePngIsAnImage(): void
    {
        if (! QrImage::canRenderPng()) {
            $this->markTestSkipped('ext-gd is not loaded.');
        }

        $png  = (new PaymentQr('FAKEQR|payload', 'Label', 'Caption', FakePaymentQrProvider::class))->png();
        $size = getimagesizefromstring($png);

        $this->assertStringStartsWith("\x89PNG", $png);
        $this->assertNotFalse($size);
        $this->assertSame($size[0], $size[1]);
    }

    private function request(string $currency = 'EUR'): PaymentQrRequest
    {
        return new PaymentQrRequest(
            iban: 'DE89 3704 0044 0532 0130 00',
            amount: 2490,
            currency: $currency,
            bic: 'DEMODEFF',
            reference: '2026000123',
            beneficiary: 'Demo Ltd',
            note: 'Order 2026000123',
        );
    }
}
