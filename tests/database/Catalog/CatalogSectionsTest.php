<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use IgniterShop\Catalog\Services\CatalogExporter;
use IgniterShop\Catalog\Services\CatalogImporter;
use IgniterShop\Catalog\Services\SettingsSection;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\Services\PagesSection;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The shop's settings, pictures and pages in catalog:export and
 * catalog:import.
 *
 * @internal
 */
final class CatalogSectionsTest extends DatabaseTestCase
{
    private string $root;
    private string $public;
    private string $out;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root   = WRITEPATH . 'tests-site/' . bin2hex(random_bytes(6)) . '/';
        $this->public = $this->root . 'public/';
        $this->out    = $this->root . 'export/';
        mkdir($this->public . 'media/brand', 0o755, true);
        mkdir($this->out, 0o755, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);

        parent::tearDown();
    }

    public function testSettingsAndTheirPicturesComeBackIntoAnEmptyShop(): void
    {
        $this->png('media/site/hero.png');
        $this->png('media/team/anna.png');
        file_put_contents($this->public . 'media/brand/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');

        $menu   = json_encode([['label' => 'About', 'url' => '/about', 'side' => 'left', 'categories' => false]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $values = [
            'Shop.name'       => 'Demo Shop',
            'Shop.logo'       => 'media/brand/logo.svg',
            'Shop.menu'       => $menu,
            'Home.heroTitle'  => 'Made by hand',
            'Home.heroImage1' => 'media/site/hero.png',
            'About.people'    => "Anna | Founder | | media/team/anna.png\nBen | Maker | |",
            'Seller.city'     => 'Demo City',
        ];

        foreach ($values as $key => $value) {
            setting($key, $value);
        }

        setting('Languages.enabled', [Locales::second()]);

        $export = $this->exporter()->export();
        $data   = $export['catalog']['settings'];

        $this->assertSame('Demo Shop', $data['Shop']['name']);
        $this->assertSame($menu, $data['Shop']['menu']);
        $this->assertSame([Locales::second()], $data['Languages']['enabled']);
        $this->assertSame(['media/brand/logo.svg', 'media/site/hero.png', 'media/team/anna.png'], $this->sorted($data['files']));
        $this->assertSame($this->public . 'media/site/hero.png', $export['files']['public/media/site/hero.png']);
        // Defaults are not exported, only what the shop stored
        $this->assertArrayNotHasKey('description', $data['Shop']);

        $this->write($export);

        // A new shop: no settings, no pictures
        foreach (array_keys($values) as $key) {
            service('settings')->forget($key);
        }

        service('settings')->forget('Languages.enabled');
        $this->removeTree($this->public);
        mkdir($this->public, 0o755, true);
        cache()->delete(ShopSettings::CACHE_KEY);

        (new CatalogImporter(sections: [$this->settingsSection()]))->import(json_decode((string) json_encode($export['catalog']), true), $this->out);

        foreach ($values as $key => $value) {
            $this->assertSame($value, setting($key), $key);
        }

        $this->assertSame([Locales::second()], setting('Languages.enabled'));
        $this->assertFileEquals($this->out . 'public/media/site/hero.png', $this->public . 'media/site/hero.png');
        $this->assertFileExists($this->public . 'media/team/anna.png');
        $this->assertFileExists($this->public . 'media/brand/logo.svg');
        $this->assertSame('Demo Shop', cache(ShopSettings::CACHE_KEY));
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);

        // The same again is the same export
        $this->assertSame($export['catalog']['settings'], $this->exporter()->export()['catalog']['settings']);
    }

    public function testTranslationsAndHiddenSectionsComeBack(): void
    {
        $settings = service('settings');
        $settings->set('Home.heroTitle', 'Ručne robené');
        $settings->set('Home.heroTitle', 'New season', 'lang:en');
        $settings->set('Home.bandItems', "Gifts\nToys", 'lang:en');
        $settings->set('Home.hidden', ['promo2', 'band']);
        $settings->set('About.title', 'O nás');
        $settings->set('About.title', 'Über uns', 'lang:de');
        $settings->set('About.hidden', ['facts']);
        // Not listed, so not carried in any language
        $settings->set('Mail.host', 'smtp.example.com', 'lang:en');

        $data = $this->exporter()->export()['catalog']['settings'];

        $this->assertSame(['promo2', 'band'], $data['Home']['hidden']);
        $this->assertSame(['facts'], $data['About']['hidden']);
        $this->assertSame([
            'de' => ['About' => ['title' => 'Über uns']],
            'en' => ['Home' => ['heroTitle' => 'New season', 'bandItems' => "Gifts\nToys"]],
        ], $data['translations']);

        foreach (['Home.heroTitle', 'Home.bandItems'] as $key) {
            $settings->forget($key);
            $settings->forget($key, 'lang:en');
        }

        $settings->forget('About.title');
        $settings->forget('About.title', 'lang:de');
        $settings->forget('Home.hidden');
        $settings->forget('About.hidden');

        $log = $this->settingsSection()->import(json_decode((string) json_encode($data), true), $this->out);

        $this->assertSame('Ručne robené', $settings->get('Home.heroTitle'));
        $this->assertSame('New season', $settings->get('Home.heroTitle', 'lang:en'));
        $this->assertSame("Gifts\nToys", $settings->get('Home.bandItems', 'lang:en'));
        $this->assertSame('Über uns', $settings->get('About.title', 'lang:de'));
        // A language without its own value falls back to the shop-wide one
        $this->assertSame('O nás', $settings->get('About.title', 'lang:en'));
        $this->assertSame(['promo2', 'band'], $settings->get('Home.hidden'));
        $this->assertSame(['facts'], $settings->get('About.hidden'));
        $this->assertMatchesRegularExpression('/\ASettings: \d+ values, 3 translations, 0 files\z/', (string) end($log));
        $this->assertSame($data, $this->exporter()->export()['catalog']['settings']);
    }

    public function testInvalidTranslationsAreSkipped(): void
    {
        $log = $this->settingsSection()->import([
            'Home'         => ['hidden' => ['promo1', 'unknown']],
            'translations' => [
                '../../etc' => ['Home' => ['heroTitle' => 'X']],
                'en'        => [
                    'Home' => ['heroTitle' => 'New season', 'heroPrimaryUrl' => 'javascript:alert(1)', 'hidden' => ['promo1']],
                    'Mail' => ['host' => 'smtp.attacker.example'],
                ],
                'de' => 'not a group',
            ],
        ], $this->out);

        $settings = service('settings');
        $this->assertSame('New season', $settings->get('Home.heroTitle', 'lang:en'));
        $this->assertNotSame('javascript:alert(1)', $settings->get('Home.heroPrimaryUrl', 'lang:en'));
        $this->assertNotSame('smtp.attacker.example', $settings->get('Mail.host', 'lang:en'));
        $this->assertSame([], $settings->get('Home.hidden'));
        $this->assertSame(0, $this->db->table('settings')->where('context', 'lang:../../etc')->countAllResults());
        $this->assertContains('Settings: translations of ../../etc skipped', $log);
        $this->assertContains('Settings: translations of de skipped', $log);
        $this->assertContains('Settings: Home.hidden (en) is not imported, skipped', $log);
        $this->assertContains('Settings: Mail.host (en) is not imported, skipped', $log);
        $this->assertSame('Settings: 0 values, 1 translations, 0 files', end($log));
    }

    public function testMailSettingsAndCredentialsAreNeverExported(): void
    {
        setting('Mail.host', 'smtp.example.com');
        setting('Mail.password', 'secret');
        setting('Shop.name', 'Demo Shop');

        $data = $this->exporter()->export()['catalog']['settings'];

        $this->assertArrayNotHasKey('Mail', $data);

        // Not even when an installation lists them by mistake
        $section = new SettingsSection(publicPath: $this->public, allowed: ['Mail.host' => '', 'Shop.apiKey' => '', 'Shop.name' => '']);
        setting('Shop.apiKey', 'key');

        $this->assertSame(['Shop' => ['name' => 'Demo Shop']], $section->export()['data']);
    }

    public function testKeysOutsideTheListAndInvalidValuesAreIgnored(): void
    {
        $log = $this->settingsSection()->import([
            'Shop' => [
                'name'      => 'Demo Shop',
                'logoWidth' => 999,
                'menu'      => json_encode([['label' => 'X', 'url' => 'javascript:alert(1)', 'side' => 'left']]),
            ],
            'Home' => ['heroPrimaryUrl' => 'javascript:alert(1)', 'heroTitle' => ['not', 'a', 'string']],
            'Mail' => ['host' => 'smtp.attacker.example'],
            'App'  => ['baseURL' => 'https://attacker.example/'],
        ], $this->out);

        $this->assertSame('Demo Shop', setting('Shop.name'));
        $this->assertNotSame(999, setting('Shop.logoWidth'));
        $this->assertNull(service('settings')->get('Shop.menu'));
        $this->assertNotSame('javascript:alert(1)', setting('Home.heroPrimaryUrl'));
        $this->assertNotSame('smtp.attacker.example', setting('Mail.host'));
        $this->assertNotSame('https://attacker.example/', setting('App.baseURL'));
        $this->assertContains('Settings: Mail.host is not imported, skipped', $log);
        $this->assertContains('Settings: Home.heroTitle must be a single value, skipped', $log);
        $this->assertSame('Settings: 1 values, 0 files', end($log));
    }

    public function testFilesOutsideTheImportDirectoryOrNotPicturesAreRefused(): void
    {
        file_put_contents($this->root . 'outside.png', 'x');
        mkdir($this->out . 'public/media', 0o755, true);
        file_put_contents($this->out . 'public/media/shell.php', '<?php echo 1;');
        file_put_contents($this->out . 'public/media/fake.png', '<?php echo 1;');
        file_put_contents($this->out . 'public/media/evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        file_put_contents($this->out . 'public/media/link.svg', '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><a xlink:href="&#106;avascript:alert(1)"><rect width="9" height="9"/></a></svg>');

        $log = $this->settingsSection()->import(['files' => [
            '../outside.png',
            '../../outside.png',
            '/etc/passwd.png',
            $this->root . 'outside.png',
            'media/shell.php',
            'media/fake.png',
            'media/evil.svg',
            'media/link.svg',
            ['array'],
        ]], $this->out);

        $this->assertSame('Settings: 0 values, 0 files', end($log));
        $this->assertContains('Settings: file refused: ../outside.png', $log);
        $this->assertContains('Settings: file refused: /etc/passwd.png', $log);
        $this->assertContains('Settings: file refused: media/shell.php', $log);
        $this->assertContains('Settings: not a picture: media/fake.png', $log);
        $this->assertContains('Settings: not a picture: media/evil.svg', $log);
        $this->assertContains('Settings: not a picture: media/link.svg', $log);
        $this->assertSame([], glob($this->public . 'media/*.*') ?: []);
    }

    public function testPagesAreMatchedByCodeAndRecordAVersion(): void
    {
        $service = new PageService();
        $pageId  = $service->create(['code' => 'terms', 'is_published' => true, 'show_in_footer' => true, 'position' => 2], [
            Locales::default() => ['title' => 'Obchodné podmienky', 'body' => 'Pôvodný text.'],
            Locales::second()  => ['title' => 'Terms', 'body' => 'Original text.'],
        ]);
        $service->create(['position' => 3], [Locales::default() => ['title' => 'O nás', 'slug' => 'o-nas', 'body' => 'Text.']]);

        $export = (new CatalogExporter(sections: [new PagesSection()]))->export();
        $pages  = $export['catalog']['pages'];

        $this->assertSame('terms', $pages[0]['code']);
        $this->assertTrue($pages[0]['published']);
        $this->assertSame([Locales::default() => 'Pôvodný text.', Locales::second() => 'Original text.'], $pages[0]['body']);
        $this->assertArrayNotHasKey('code', $pages[1]);

        // The shop changed the texts since; the import puts them back
        $service->update($pageId, [], [Locales::default() => ['title' => 'Obchodné podmienky', 'body' => 'Iný text.']]);
        $this->assertSame(2, $service->currentVersion('terms'));

        $importer = new CatalogImporter(sections: [new PagesSection()]);
        $importer->import(['pages' => $pages], $this->out);

        $this->assertSame('Pôvodný text.', $service->publishedByCode('terms', Locales::default())?->body);
        $this->assertSame(3, $service->currentVersion('terms'));
        $this->assertSame(2, $this->db->table('pages')->countAllResults());
        $this->assertContains('Pages: 0 new, 2 updated', $importer->log);
        $this->assertSame($pages, (new CatalogExporter(sections: [new PagesSection()]))->export()['catalog']['pages']);
    }

    public function testNoSettingsLeavesTheShopAlone(): void
    {
        $importer = new CatalogImporter(sections: [$this->settingsSection()]);
        $importer->import(['settings' => ['Shop' => ['name' => 'Supplier']], 'unknown' => ['x' => 1]], $this->out, false, false);

        $this->assertNotSame('Supplier', setting('Shop.name'));
        $this->assertSame([], $importer->log);

        // Unknown keys are ignored when the sections run too
        $importer->import(['unknown' => ['x' => 1]], $this->out);
        $this->assertSame([], $importer->log);
    }

    private function exporter(): CatalogExporter
    {
        return new CatalogExporter(sections: [$this->settingsSection()]);
    }

    private function settingsSection(): SettingsSection
    {
        return new SettingsSection(publicPath: $this->public);
    }

    private function png(string $path): void
    {
        $file = $this->public . $path;

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0o755, true);
        }

        $image = imagecreatetruecolor(4, 4);
        imagepng($image, $file);
    }

    /**
     * @param array{catalog: array<string, mixed>, files: array<string, string>} $export
     */
    private function write(array $export): void
    {
        foreach ($export['files'] as $target => $source) {
            $path = $this->out . $target;

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0o755, true);
            }

            copy($source, $path);
        }
    }

    /**
     * @param list<string> $list
     *
     * @return list<string>
     */
    private function sorted(array $list): array
    {
        sort($list);

        return $list;
    }

    private function removeTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
