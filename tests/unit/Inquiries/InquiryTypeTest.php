<?php

declare(strict_types=1);

namespace Tests\Unit\Inquiries;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Data\InquiryDetail;
use IgniterShop\Inquiries\Data\InquiryProduct;
use IgniterShop\Inquiries\Drivers\BaseInquiryType;
use IgniterShop\Inquiries\Drivers\UnknownInquiryType;
use IgniterShop\Inquiries\Entities\Inquiry;
use IgniterShop\Inquiries\Libraries\InquiryTypeRegistry;
use IgniterShop\Testing\Inquiries\SampleInquiryType;
use InvalidArgumentException;
use ReflectionClass;
use stdClass;
use UnexpectedValueException;

/**
 * The registry of request types and what each type decides on the entity:
 * texts, detail rows, summary, line description and personalisation.
 *
 * @internal
 */
final class InquiryTypeTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        Services::resetSingle('inquiryTypes');

        parent::tearDown();
    }

    public function testThePlatformRegistersNoTypeOfItsOwn(): void
    {
        // Packages append theirs from their Registrars
        $this->assertSame([], (new ReflectionClass(InquiriesConfig::class))->getProperty('types')->getDefaultValue());
    }

    public function testTheRegistryResolvesTheConfiguredTypes(): void
    {
        $this->registerSampleType();
        $types = service('inquiryTypes');

        $this->assertSame(SampleInquiryType::KEY, array_key_last($types->all()));
        $this->assertTrue($types->has(SampleInquiryType::KEY));
        $this->assertInstanceOf(SampleInquiryType::class, $types->get(SampleInquiryType::KEY));
        $this->assertFalse($types->has('gift_wrap'));

        $this->expectException(InvalidArgumentException::class);
        $types->get('gift_wrap');
    }

    public function testAClassThatIsNoTypeIsRefused(): void
    {
        $config        = new InquiriesConfig();
        $config->types = [stdClass::class]; // @phpstan-ignore assign.propertyType

        $this->expectException(UnexpectedValueException::class);
        new InquiryTypeRegistry($config);
    }

    public function testAStoredRowOfARemovedTypeStillShowsItsDetails(): void
    {
        $inquiry = new Inquiry(['type' => 'gift_wrap', 'number' => 'P2026000003', 'details' => ['paper' => 'red', 'ribbon' => true, 'note' => null]]);

        $this->assertInstanceOf(UnknownInquiryType::class, $inquiry->type());
        $this->assertSame('gift_wrap', $inquiry->type()->key());
        $this->assertSame('Other (gift_wrap)', $inquiry->type()->label('en'));
        $this->assertSame(self::rows([new InquiryDetail('paper', 'paper', 'red'), new InquiryDetail('ribbon', 'ribbon', '1')]), self::rows($inquiry->detailRows()));
        $this->assertSame('red', $inquiry->summary());
        $this->assertNull($inquiry->personalization());
        $this->assertSame('Other (gift_wrap), quote P2026000003', $inquiry->lineDescription('en'));
        $this->assertSame(lang('Inquiries.quote.noWithdrawal'), $inquiry->text('quote.noWithdrawal'));
    }

    public function testASampleRequestShowsItsSize(): void
    {
        $this->registerSampleType();
        $inquiry = new Inquiry(['type' => SampleInquiryType::KEY, 'number' => 'P2026000001', 'details' => ['size' => '120 × 80 cm']]);

        $this->assertInstanceOf(SampleInquiryType::class, $inquiry->type());
        $this->assertSame(self::rows([new InquiryDetail('size', SampleInquiryType::SIZE_LABEL, '120 × 80 cm')]), self::rows($inquiry->detailRows('en')));
        $this->assertSame('120 × 80 cm', $inquiry->summary());
        $this->assertNull($inquiry->personalization());
        $this->assertSame('120 × 80 cm, quote P2026000001', $inquiry->lineDescription('en'));
        $this->assertSame(lang('Inquiries.quote.noWithdrawal'), $inquiry->text('quote.noWithdrawal'));
        $this->assertSame(lang('Inquiries.lineName', [], 'en'), $inquiry->text('lineName', [], 'en'));
    }

    public function testATypesOwnTextsOverrideOnlyWhatDiffers(): void
    {
        $type = new class () extends BaseInquiryType {
            public function key(): string
            {
                return 'gift_wrap';
            }

            public function label(?string $locale = null): string
            {
                return 'Gift wrap';
            }

            public function fields(): array
            {
                return [];
            }

            public function rules(?InquiryProduct $product): array
            {
                return [];
            }

            public function detailRows(Inquiry $inquiry, ?string $locale = null): array
            {
                return [];
            }

            // Any existing group of lines will do for the test
            protected function textPrefix(): string
            {
                return 'Inquiries.mail';
            }
        };

        // Its own wording where it has one, the shared text otherwise
        $this->assertSame(lang('Inquiries.mail.footer', [], 'en'), $type->text('footer', [], 'en'));
        $this->assertSame(lang('Inquiries.mail.quote.subject', ['P2026000002'], 'en'), $type->text('mail.quote.subject', ['P2026000002'], 'en'));
        $this->assertSame('Quote P2026000002', $type->text('mail.quote.subject', ['P2026000002'], 'en'));
    }

    private function registerSampleType(): void
    {
        config(InquiriesConfig::class)->types[] = SampleInquiryType::class;
        Services::resetSingle('inquiryTypes');
    }

    /**
     * @param list<InquiryDetail> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows): array
    {
        return array_map(get_object_vars(...), $rows);
    }
}
