<?php

declare(strict_types=1);

namespace Tests\Unit\Returns;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Core\Config\Calendar as CalendarConfig;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Core\Libraries\WeekendCalendar;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Enums\ComplaintStatus;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Libraries\IbanCipher;
use IgniterShop\Returns\Libraries\WithdrawalWindow;
use IgniterShop\Returns\Services\ComplaintNumberGenerator;
use IgniterShop\Testing\SampleIban;
use ReflectionClass;

/**
 * @internal
 */
final class ReturnsRulesTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        // A mocked calendar would otherwise reach later tests.
        Services::resetSingle('workingDayCalendar');

        parent::tearDown();
    }

    public function testTheDeadlineIsTheEndOfTheFourteenthDay(): void
    {
        $deadline = WithdrawalWindow::deadlineFrom(Time::parse('2026-11-02 10:15:00'), 14, $this->weekendCalendar());

        $this->assertSame('2026-11-16 23:59:59', $deadline->toDateTimeString());
    }

    public function testADeadlineOnAWeekendMovesToMonday(): void
    {
        $calendar = $this->weekendCalendar();

        $this->assertSame('2026-11-23 23:59:59', WithdrawalWindow::deadlineFrom(Time::parse('2026-11-07 09:00:00'), 14, $calendar)->toDateTimeString());
        $this->assertSame('2026-11-23 23:59:59', WithdrawalWindow::deadlineFrom(Time::parse('2026-11-08 09:00:00'), 14, $calendar)->toDateTimeString());
    }

    public function testThePlatformsCalendarKnowsNoPublicHolidays(): void
    {
        // Thursday 24 December 2026: a working day without a country pack.
        $this->assertSame('2026-12-24 23:59:59', WithdrawalWindow::deadlineFrom(Time::parse('2026-12-10 08:00:00'), 14, $this->weekendCalendar())->toDateTimeString());
    }

    public function testTheDeadlineFollowsTheShopsCalendar(): void
    {
        // A calendar on which only Wednesdays are worked.
        $wednesdays = new class () implements WorkingDayCalendarInterface {
            public function isWorkingDay(Time $day): bool
            {
                return $day->format('N') === '3';
            }

            public function nextWorkingDay(Time $day): Time
            {
                while (! $this->isWorkingDay($day)) {
                    $day = $day->addDays(1);
                }

                return $day;
            }

            public function addWorkingDays(Time $day, int $days): Time
            {
                return $this->nextWorkingDay($day->addDays($days * 7));
            }
        };

        Services::injectMock('workingDayCalendar', $wednesdays);

        // Monday 16 November 2026 moves to Wednesday the 18th.
        $this->assertSame('2026-11-18 23:59:59', WithdrawalWindow::deadlineFrom(Time::parse('2026-11-02 10:15:00'), 14)->toDateTimeString());
    }

    public function testTheLegalPeriodsDefaultToTheEuOnes(): void
    {
        // The class defaults, whatever a Registrar or the environment sets.
        $defaults = get_class_vars(ReturnsConfig::class);

        $this->assertSame(14, $defaults['withdrawalDays']);
        $this->assertSame(14, $defaults['goodsReturnDays']);
        $this->assertSame(14, $defaults['refundDays']);
        $this->assertSame(30, $defaults['complaintDays']);
        $this->assertTrue($defaults['refundShippingOnFullWithdrawal']);
    }

    /**
     * The platform's texts name no national act; a country pack adds the
     * citation. The files are read directly, so an installed pack does not
     * change what is checked.
     */
    public function testThePlatformsTextsCiteNoNationalAct(): void
    {
        $domains = dirname((string) (new ReflectionClass(ReturnsConfig::class))->getFileName(), 3);

        foreach (['Returns', 'Inquiries'] as $domain) {
            foreach (['en', 'sk'] as $locale) {
                $file = $domains . '/' . $domain . '/Language/' . $locale . '/' . $domain . '.php';
                $this->assertFileExists($file);

                $text = (string) file_get_contents($file);

                foreach (['§', '108/2024', 'Z. z.', 'Coll.'] as $citation) {
                    $this->assertStringNotContainsString($citation, $text, $file);
                }
            }
        }
    }

    public function testTheTextsTakeThePeriodsFromTheConfig(): void
    {
        foreach (['en', 'sk'] as $locale) {
            $this->assertStringContainsString('21', (string) lang('Returns.withdrawal.deadline', ['1. 1. 2027', 21], $locale));
            $this->assertStringContainsString('21', (string) lang('Returns.withdrawal.deadlineAfterDelivery', [21], $locale));
            $this->assertStringContainsString('21', (string) lang('Returns.withdrawal.sentBody', ['jana@example.com', 21], $locale));
            $this->assertStringContainsString('45', (string) lang('Returns.complaint.intro', [45], $locale));
            $this->assertStringContainsString('45', (string) lang('Returns.mail.complaint.received.deadline', ['1. 1. 2027', 45], $locale));

            $next = lang('Returns.mail.withdrawal.received.next', [21, 28], $locale);
            $this->assertStringContainsString('21', (string) $next);
            $this->assertStringContainsString('28', (string) $next);
        }

        $this->assertSame('You can withdraw from the contract until 16. 11. 2026 (14 days from delivery).', lang('Returns.withdrawal.deadline', ['16. 11. 2026', 14], 'en'));
        $this->assertSame('Od zmluvy môžete odstúpiť do 16. 11. 2026 (14 dní od doručenia tovaru).', lang('Returns.withdrawal.deadline', ['16. 11. 2026', 14], 'sk'));
        $this->assertStringContainsString('(3 dni od', (string) lang('Returns.withdrawal.deadline', ['16. 11. 2026', 3], 'sk'));
    }

    public function testWithdrawalTransitions(): void
    {
        $this->assertSame([WithdrawalStatus::GoodsReceived, WithdrawalStatus::Rejected], WithdrawalStatus::Received->next());
        $this->assertTrue(WithdrawalStatus::GoodsReceived->canChangeTo(WithdrawalStatus::Refunded));
        $this->assertFalse(WithdrawalStatus::Received->canChangeTo(WithdrawalStatus::Refunded));
        $this->assertTrue(WithdrawalStatus::Refunded->isFinal());
        $this->assertTrue(WithdrawalStatus::Rejected->isFinal());
    }

    public function testComplaintTransitions(): void
    {
        $this->assertTrue(ComplaintStatus::Received->canChangeTo(ComplaintStatus::InProgress));
        $this->assertTrue(ComplaintStatus::Received->canChangeTo(ComplaintStatus::Resolved));
        $this->assertTrue(ComplaintStatus::InProgress->canChangeTo(ComplaintStatus::Rejected));
        $this->assertFalse(ComplaintStatus::InProgress->canChangeTo(ComplaintStatus::Received));
        $this->assertSame([], ComplaintStatus::Resolved->next());
        $this->assertTrue(ComplaintStatus::Rejected->needsResolution());
        $this->assertFalse(ComplaintStatus::InProgress->needsResolution());
    }

    public function testComplaintNumberFormat(): void
    {
        $this->assertSame('R2026000001', ComplaintNumberGenerator::format('R', 2026, 1));
        $this->assertSame('R2027123456', ComplaintNumberGenerator::format('R', 2027, 123456));
    }

    public function testIbanMask(): void
    {
        $iban = SampleIban::generate(grouped: false);

        $this->assertSame(substr($iban, 0, 4) . ' **** ' . substr($iban, -4), IbanCipher::mask(strtolower(chunk_split($iban, 4, ' '))));
        $this->assertSame('DE89 **** 3000', IbanCipher::mask('de89 3704 0044 0532 0130 00'));
    }

    private function weekendCalendar(): WeekendCalendar
    {
        $config              = new CalendarConfig();
        $config->weekendDays = '6,7';

        return new WeekendCalendar($config);
    }
}
