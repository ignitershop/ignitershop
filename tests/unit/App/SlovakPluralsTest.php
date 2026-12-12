<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Test\CIUnitTestCase;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Numbers shown with a noun take the Slovak plural form (one, few, other).
 *
 * @internal
 */
final class SlovakPluralsTest extends CIUnitTestCase
{
    #[DataProvider('provideSlovakPluralForms')]
    public function testSlovakPluralForms(string $key, int $number, string $expected): void
    {
        $this->assertSame($expected, lang($key, [$number], 'sk'));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function provideSlovakPluralForms(): iterable
    {
        yield 'days one' => ['Users.staff.invite.validity', 1, 'Odkaz platí 1 deň a dá sa použiť iba raz.'];

        yield 'days few' => ['Users.staff.invite.validity', 3, 'Odkaz platí 3 dni a dá sa použiť iba raz.'];

        yield 'days other' => ['Users.staff.invite.validity', 7, 'Odkaz platí 7 dní a dá sa použiť iba raz.'];

        yield 'minutes one' => ['Users.magicLinkMailBody', 1, 'Kliknutím na tlačidlo nižšie sa prihlásite. Odkaz platí 1 minútu.'];

        yield 'minutes few' => ['Users.magicLinkMailBody', 2, 'Kliknutím na tlačidlo nižšie sa prihlásite. Odkaz platí 2 minúty.'];

        yield 'minutes other' => ['Users.magicLinkMailBody', 10, 'Kliknutím na tlačidlo nižšie sa prihlásite. Odkaz platí 10 minút.'];

        yield 'do and genitive one' => ['Returns.withdrawal.deadlineAfterDelivery', 1, 'Od zmluvy môžete odstúpiť už teraz, najneskôr do 1 dňa od doručenia tovaru.'];

        yield 'do and genitive other' => ['Returns.withdrawal.deadlineAfterDelivery', 2, 'Od zmluvy môžete odstúpiť už teraz, najneskôr do 2 dní od doručenia tovaru.'];

        yield 'characters one' => ['Admin.search.tooShort', 1, 'Zadajte aspoň 1 znak.'];

        yield 'characters few' => ['Admin.search.tooShort', 2, 'Zadajte aspoň 2 znaky.'];

        yield 'characters other' => ['Admin.search.tooShort', 5, 'Zadajte aspoň 5 znakov.'];
    }

    public function testEnglishPluralForms(): void
    {
        $this->assertSame('The link is valid for 1 day and works only once.', lang('Users.staff.invite.validity', [1], 'en'));
        $this->assertSame('The link is valid for 2 days and works only once.', lang('Users.staff.invite.validity', [2], 'en'));
    }

    public function testEveryPluralPatternCompiles(): void
    {
        $checked = 0;

        foreach (['en', 'sk'] as $locale) {
            foreach (glob(dirname(__DIR__, 3) . '/src/*/Language/' . $locale . '/*.php') ?: [] as $file) {
                foreach ($this->flatten(require $file) as $key => $pattern) {
                    if (! str_contains($pattern, 'plural')) {
                        continue;
                    }

                    $this->assertNotNull(MessageFormatter::create($locale, $pattern), $locale . ' ' . basename($file) . ' ' . $key . ': ' . intl_get_error_message());
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(50, $checked);
    }

    /**
     * @param array<array-key, mixed> $strings
     *
     * @return array<string, string>
     */
    private function flatten(array $strings, string $prefix = ''): array
    {
        $flat = [];

        foreach ($strings as $key => $value) {
            if (is_array($value)) {
                $flat += $this->flatten($value, $prefix . $key . '.');
            } elseif (is_string($value)) {
                $flat[$prefix . $key] = $value;
            }
        }

        return $flat;
    }
}
