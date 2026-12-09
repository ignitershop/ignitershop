<?php

declare(strict_types=1);

namespace Tests\Database\Settings;

use CodeIgniter\Config\Services;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * The seller's IČ DPH decides whether the shop charges VAT.
 *
 * @internal
 */
final class VatModeTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    public function testWithoutAVatIdTheSellerIsNotAVatPayer(): void
    {
        $this->assertFalse((new VatMode())->isVatPayer());
    }

    public function testAVatIdMakesTheSellerAVatPayer(): void
    {
        $settings = new SellerSettings();
        $settings->save($settings->normalize([...$settings->all(), 'vatId' => 'SK2020123456']));

        $this->assertTrue((new VatMode())->isVatPayer());

        $settings->save($settings->normalize([...$settings->all(), 'vatId' => '']));

        $this->assertFalse((new VatMode())->isVatPayer());
    }

    public function testTheAnswerIsReadOncePerInstance(): void
    {
        $mode = new VatMode();
        $this->assertFalse($mode->isVatPayer());

        service('settings')->set('Seller.vatId', 'SK2020123456');

        $this->assertFalse($mode->isVatPayer());
        $this->assertTrue((new VatMode())->isVatPayer());
    }

    public function testAFixedAnswerSkipsTheSettings(): void
    {
        service('settings')->set('Seller.vatId', 'SK2020123456');

        $this->assertFalse((new VatMode(false))->isVatPayer());
    }

    public function testOnlyANonBlankValueIsAVatId(): void
    {
        $this->assertTrue(VatMode::isVatId('SK2020123456'));
        $this->assertFalse(VatMode::isVatId(''));
        $this->assertFalse(VatMode::isVatId('   '));
        $this->assertFalse(VatMode::isVatId(null));
    }
}
