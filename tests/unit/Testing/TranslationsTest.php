<?php

declare(strict_types=1);

namespace Tests\Unit\Testing;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Testing\Translations;

/**
 * @internal
 */
final class TranslationsTest extends CIUnitTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = WRITEPATH . 'cache/translations-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/Demo/Language/*/*.php') ?: [] as $file) {
            unlink($file);
        }

        foreach (glob($this->directory . '/Demo/Language/*', GLOB_ONLYDIR) ?: [] as $folder) {
            rmdir($folder);
        }

        foreach ([$this->directory . '/Demo/Language', $this->directory . '/Demo', $this->directory] as $folder) {
            if (is_dir($folder)) {
                rmdir($folder);
            }
        }

        parent::tearDown();
    }

    /**
     * Every language of the platform has every key of every other, with
     * the same placeholders.
     */
    public function testThePlatformsLanguagesHaveTheSameKeys(): void
    {
        $this->assertSame([], Translations::gaps(dirname(__DIR__, 3) . '/src'));
    }

    public function testReportsKeysAndFilesMissingInALanguage(): void
    {
        $this->write('en', 'Demo', ['title' => 'Title', 'form' => ['name' => 'Name', 'note' => 'Note']]);
        $this->write('sk', 'Demo', ['title' => 'Nadpis', 'form' => ['name' => 'Meno'], 'extra' => 'Navyše']);
        $this->write('en', 'Other', ['title' => 'Other']);

        $folder = $this->directory . '/Demo/Language';

        $this->assertSame([
            $folder . '/sk/Demo.php form.note: missing (in en)',
            $folder . '/en/Demo.php extra: missing (in sk)',
            $folder . '/sk/Other.php: missing',
        ], Translations::gaps($this->directory));
    }

    public function testReportsDifferentPlaceholders(): void
    {
        $this->write('en', 'Demo', [
            'greeting' => 'Hello {name}',
            'count'    => '{0, plural, =0{nobody} one{# customer} other{# customers}}',
            'steps'    => ['One', 'Two', 'Three'],
        ]);
        $this->write('sk', 'Demo', [
            'greeting' => 'Ahoj {0}',
            'count'    => '{0, plural, =0{nikto} one{# zákazník} few{# zákazníci} other{# zákazníkov}}',
            'steps'    => ['Jeden', 'Dva'],
        ]);

        $this->assertSame(
            [$this->directory . '/Demo/Language/sk/Demo.php greeting: placeholders differ from en'],
            Translations::gaps($this->directory),
        );
    }

    /**
     * @param array<string, mixed> $lines
     */
    private function write(string $locale, string $file, array $lines): void
    {
        $folder = $this->directory . '/Demo/Language/' . $locale;

        if (! is_dir($folder)) {
            mkdir($folder, 0o775, true);
        }

        file_put_contents($folder . '/' . $file . '.php', "<?php\n\nreturn " . var_export($lines, true) . ";\n");
    }
}
