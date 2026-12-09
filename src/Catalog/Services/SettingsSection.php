<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Config\Factories;
use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Settings;
use Config\Database;
use Config\Services;
use finfo;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Contracts\CatalogSectionInterface;
use IgniterShop\Catalog\Libraries\SafeSvg;

/**
 * The shop's identity and content in the export: the settings listed in
 * Config\Catalog::$settings (name, logo, home and about page texts, seller
 * details, …) grouped by class, and the pictures under public/ they point
 * to, copied to `public/<path>` in the export directory.
 *
 *     "settings": {
 *       "Shop": {"name": "Demo Shop", "logo": "media/brand/logo.svg"},
 *       "Languages": {"enabled": ["en"]},
 *       "Home": {"heroTitle": "Welcome", "hidden": ["promo2"]},
 *       "translations": {"de": {"Home": {"heroTitle": "Willkommen"}}},
 *       "files": ["media/brand/logo.svg"]
 *     }
 *
 * `translations` holds the values stored for another language (the
 * settings context `lang:<locale>`, see
 * IgniterShop\Shop\Services\ContentSettings), by locale, then group; a
 * file without it imports as before. Only stored values are exported, not defaults. On import a key outside
 * the list is ignored, a value is checked against its rules, and a file is
 * copied only when it is a picture with a safe path that stays inside both
 * the import directory and public/.
 */
class SettingsSection implements CatalogSectionInterface
{
    /**
     * A picture under public/, never outside it: no `..`, no leading slash.
     * The same as IgniterShop\Shop\Services\ContentSettings::IMAGE_PATTERN.
     */
    public const string IMAGE_PATTERN = '/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g|avif)\z/i';

    /**
     * Where the pictures go, relative to the export directory.
     */
    public const string FILES = 'public';

    /**
     * Longest value accepted for any setting, whatever its rules say.
     */
    public const int MAX_LENGTH = 20000;

    /**
     * Largest picture copied in.
     */
    public const int MAX_FILE_BYTES = 10 * 1024 * 1024;

    /**
     * Never carried, even when listed: credentials stay in the shop.
     */
    private const string SECRET = '/pass|secret|token|api_?key|credential|private/i';

    /**
     * Key of the translations in the section, and the settings context
     * prefix of a language's values.
     */
    public const string TRANSLATIONS = 'translations';

    public const string LANGUAGE_CONTEXT = 'lang:';

    /**
     * A locale as a context may name it: `en`, `pt-BR`, `zh_Hant`.
     */
    private const string LOCALE_PATTERN = '/\A[a-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?\z/';

    /**
     * Groups never carried, even when listed.
     *
     * @var list<string>
     */
    private const array FORBIDDEN_GROUPS = ['Mail'];

    /**
     * MIME types a picture of each extension may have.
     *
     * @var array<string, list<string>>
     */
    private const array MIME_TYPES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif'],
        'svg'  => ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'],
    ];

    private readonly Settings $settings;
    private readonly string $publicPath;

    /**
     * @param array<string, string>|null $allowed Class.property => rules; default Config\Catalog::$settings
     */
    public function __construct(
        ?Settings $settings = null,
        ?string $publicPath = null,
        private readonly ?array $allowed = null,
    ) {
        $this->settings   = $settings ?? service('settings');
        $this->publicPath = rtrim($publicPath ?? FCPATH, '/') . '/';
    }

    public function key(): string
    {
        return 'settings';
    }

    public function export(): array
    {
        $stored = $this->storedKeys();
        $data   = [];
        $paths  = [];

        foreach ($this->allowedKeys() as $key => ['group' => $group, 'property' => $property, 'list' => $isList]) {
            if (! isset($stored[$this->className($group)][$property])) {
                continue;
            }

            $value = $this->settings->get($key);

            if ($isList ? ! self::isScalarList($value) : ! is_scalar($value)) {
                continue;
            }

            $data[$group][$property] = $value;

            foreach (is_array($value) ? $value : [$value] as $item) {
                foreach ($this->picturesIn((string) $item) as $path) {
                    $paths[$path] = true;
                }
            }
        }

        $translations = $this->exportTranslations();

        if ($translations !== []) {
            $data[self::TRANSLATIONS] = $translations;
        }

        if ($data === []) {
            return ['data' => [], 'files' => []];
        }

        $files = [];

        foreach (array_keys($paths) as $path) {
            $files[self::FILES . '/' . $path] = $this->publicPath . $path;
        }

        if ($paths !== []) {
            $data['files'] = array_keys($paths);
        }

        return ['data' => $data, 'files' => $files];
    }

    public function import(array $data, string $directory): array
    {
        $log     = [];
        $allowed = $this->allowedKeys();
        $count   = 0;

        foreach ($data as $group => $values) {
            if ($group === 'files' || $group === self::TRANSLATIONS) {
                continue;
            }

            if (! is_array($values)) {
                $log[] = 'Settings: ' . $group . ' is not a group of values, skipped';

                continue;
            }

            $count += $this->importGroup((string) $group, $values, $allowed, $log);
        }

        $translated = $this->importTranslations($data[self::TRANSLATIONS] ?? null, $allowed, $log);
        $copied     = $this->importFiles(is_array($data['files'] ?? null) ? $data['files'] : [], $directory, $log);
        $log[]      = $translated === 0
            ? sprintf('Settings: %d values, %d files', $count, $copied)
            : sprintf('Settings: %d values, %d translations, %d files', $count, $translated, $copied);

        return $log;
    }

    /**
     * Whether a path is a picture under public/ that may be copied in.
     */
    public static function isSafePath(string $path): bool
    {
        return preg_match(self::IMAGE_PATTERN, $path) === 1 && ! str_contains($path, '//');
    }

    /**
     * Values stored for other languages: locale => group => property =>
     * value, for the allowed single-value settings only.
     *
     * @return array<string, array<string, array<string, bool|float|int|string>>>
     */
    private function exportTranslations(): array
    {
        $allowed      = array_filter($this->allowedKeys(), static fn (array $key): bool => ! $key['list']);
        $translations = [];

        foreach ($this->storedTranslationKeys() as $context => $classes) {
            $locale = substr($context, strlen(self::LANGUAGE_CONTEXT));

            foreach ($allowed as $key => ['group' => $group, 'property' => $property]) {
                if (! isset($classes[$this->className($group)][$property])) {
                    continue;
                }

                $value = $this->settings->get($key, $context);

                if (is_scalar($value)) {
                    $translations[$locale][$group][$property] = $value;
                }
            }
        }

        ksort($translations);

        return $translations;
    }

    /**
     * Stores the translations of an import, checked like the values of
     * the default language.
     *
     * @param array<string, array{group: string, property: string, list: bool}> $allowed
     * @param list<string>                                                      $log
     */
    private function importTranslations(mixed $translations, array $allowed, array &$log): int
    {
        if ($translations === null) {
            return 0;
        }

        if (! is_array($translations)) {
            $log[] = 'Settings: translations are not a group of languages, skipped';

            return 0;
        }

        $count = 0;

        foreach ($translations as $locale => $groups) {
            if (! is_string($locale) || preg_match(self::LOCALE_PATTERN, $locale) !== 1 || ! is_array($groups)) {
                $log[] = 'Settings: translations of ' . $locale . ' skipped';

                continue;
            }

            foreach ($groups as $group => $values) {
                if (! is_array($values)) {
                    $log[] = 'Settings: ' . $group . ' (' . $locale . ') is not a group of values, skipped';

                    continue;
                }

                $count += $this->importGroup((string) $group, $values, $allowed, $log, self::LANGUAGE_CONTEXT . $locale);
            }
        }

        return $count;
    }

    /**
     * @param array<array-key, mixed>                                           $values
     * @param array<string, array{group: string, property: string, list: bool}> $allowed
     * @param list<string>                                                      $log
     * @param string|null                                                       $context a language's context; its values fall back to the shop-wide ones
     */
    private function importGroup(string $group, array $values, array $allowed, array &$log, ?string $context = null): int
    {
        $suffix = $context === null ? '' : ' (' . substr($context, strlen(self::LANGUAGE_CONTEXT)) . ')';

        $accepted = [];
        $rules    = [];
        $lists    = [];

        foreach ($values as $property => $value) {
            $key = $group . '.' . $property;

            if (! isset($allowed[$key]) || ($context !== null && $allowed[$key]['list'])) {
                $log[] = 'Settings: ' . $key . $suffix . ' is not imported, skipped';

                continue;
            }

            $error = $this->checkValue($value, $allowed[$key]['list']);

            if ($error !== null) {
                $log[] = 'Settings: ' . $key . ' ' . $error . ', skipped';

                continue;
            }

            $accepted[(string) $property] = $value;
            $rule                         = $this->rulesFor($key);

            if ($rule === '') {
                continue;
            }

            if ($allowed[$key]['list']) {
                $lists[(string) $property] = $rule;
            } elseif ($value !== '' && $value !== null) {
                $rules[(string) $property] = $rule;
            }
        }

        foreach ($this->invalid($accepted, $rules, $lists) as $property => $message) {
            $log[] = 'Settings: ' . $group . '.' . $property . ': ' . $message . ', skipped';
            unset($accepted[$property]);
        }

        if ($accepted === []) {
            return 0;
        }

        $before = [];

        foreach ($accepted as $property => $value) {
            $before[$property . $suffix] = $this->settings->get($group . '.' . $property, $context);

            if ($value === null || $value === '' || $value === []) {
                $this->settings->forget($group . '.' . $property, $context);
            } else {
                $this->settings->set($group . '.' . $property, is_array($value) ? array_values($value) : $value, $context);
            }
        }

        $after = [];

        foreach (array_keys($accepted) as $property) {
            $after[$property . $suffix] = $this->settings->get($group . '.' . $property, $context);
        }

        Events::trigger('settings.saved', $group, $before, $after);

        return count($accepted);
    }

    /**
     * Why a value cannot be stored, or null: a scalar for a plain setting,
     * a list of scalars for a list one, never longer than MAX_LENGTH.
     */
    private function checkValue(mixed $value, bool $isList): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($isList) {
            if (! self::isScalarList($value)) {
                return 'must be a list of values';
            }

            $value = implode("\n", array_map(strval(...), $value));
        } elseif (! is_scalar($value)) {
            return 'must be a single value';
        }

        return mb_strlen((string) $value) > self::MAX_LENGTH ? 'is too long' : null;
    }

    /**
     * Errors by property: the group's values against their rules (rules
     * may refer to another field of the group, e.g. the country), each
     * item of a list against the list's rules.
     *
     * @param array<string, mixed>  $values
     * @param array<string, string> $rules
     * @param array<string, string> $lists
     *
     * @return array<string, string>
     */
    private function invalid(array $values, array $rules, array $lists): array
    {
        $errors = [];

        if ($rules !== []) {
            $data = [];

            foreach ($values as $property => $value) {
                $data[$property] = is_array($value) ? '' : (string) $value;
            }

            $validation = Services::validation(null, false);

            if (! $validation->setRules($rules)->run($data)) {
                $errors = $validation->getErrors();
            }
        }

        foreach ($lists as $property => $rule) {
            foreach ((array) ($values[$property] ?? []) as $item) {
                $validation = Services::validation(null, false);

                if (! $validation->setRules(['item' => ['label' => $property, 'rules' => $rule]])->run(['item' => (string) $item])) {
                    $errors[$property] = $validation->getError('item');

                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Copies the listed pictures from `<directory>/public/` into public/
     * when missing there or different.
     *
     * @param array<array-key, mixed> $files
     * @param list<string>            $log
     */
    private function importFiles(array $files, string $directory, array &$log): int
    {
        $copied = 0;

        foreach ($files as $path) {
            if (! is_string($path) || ! self::isSafePath($path)) {
                $log[] = 'Settings: file refused: ' . (is_string($path) ? $path : gettype($path));

                continue;
            }

            $source = CatalogImporter::fileInside($directory, self::FILES . '/' . $path);

            if ($source === null) {
                $log[] = 'Settings: file not found: ' . $path;

                continue;
            }

            if (! $this->isPicture($source, $path)) {
                $log[] = 'Settings: not a picture: ' . $path;

                continue;
            }

            $target = $this->targetFor($path);

            if ($target === null) {
                $log[] = 'Settings: file refused: ' . $path;

                continue;
            }

            if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $source)) {
                continue;
            }

            if (copy($source, $target)) {
                $copied++;
            } else {
                $log[] = 'Settings: could not copy ' . $path;
            }
        }

        return $copied;
    }

    /**
     * The path in public/ to write to, or null when it would end up outside
     * public/ (a link in between) or is a link itself.
     */
    private function targetFor(string $path): ?string
    {
        $root = realpath($this->publicPath);

        if ($root === false) {
            return null;
        }

        $target = $this->publicPath . $path;
        $parent = dirname($target);

        if (! is_dir($parent) && ! mkdir($parent, 0o755, true) && ! is_dir($parent)) {
            return null;
        }

        $realParent = realpath($parent);

        if ($realParent === false || ($realParent !== $root && ! str_starts_with($realParent, $root . DIRECTORY_SEPARATOR))) {
            return null;
        }

        if (is_link($target) || (file_exists($target) && ! is_file($target))) {
            return null;
        }

        return $realParent . DIRECTORY_SEPARATOR . basename($target);
    }

    /**
     * Whether the file's content matches its picture extension; an SVG
     * must pass Libraries\SafeSvg (no scripts, event handlers, embedded
     * HTML or links other than to itself, checked after XML parsing).
     */
    private function isPicture(string $file, string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $size      = filesize($file);

        if ($size === false || $size === 0 || $size > self::MAX_FILE_BYTES) {
            return false;
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file);

        if (! in_array($mime, self::MIME_TYPES[$extension] ?? [], true)) {
            return false;
        }

        if ($extension !== 'svg') {
            return true;
        }

        return SafeSvg::isSafe((string) file_get_contents($file));
    }

    /**
     * Picture paths in a value: the whole value, or the cells of `a | b`
     * lines (an about page photo, an Instagram post), that are a file under
     * public/.
     *
     * @return list<string>
     */
    private function picturesIn(string $value): array
    {
        $paths = [];

        foreach (preg_split('/\R|\|/', $value) ?: [] as $cell) {
            $cell = ltrim(trim($cell), '/');

            if ($cell !== '' && self::isSafePath($cell) && is_file($this->publicPath . $cell)) {
                $paths[] = $cell;
            }
        }

        return $paths;
    }

    /**
     * The allowed settings, without anything that looks like a credential.
     *
     * @return array<string, array{group: string, property: string, list: bool}> Class.property =>
     */
    private function allowedKeys(): array
    {
        $keys = [];

        foreach (array_keys($this->allowed ?? config(Catalog::class)->settings) as $entry) {
            $isList = str_ends_with($entry, '[]');
            $key    = $isList ? substr($entry, 0, -2) : $entry;
            $parts  = explode('.', $key);

            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '' || in_array($parts[0], self::FORBIDDEN_GROUPS, true) || preg_match(self::SECRET, $parts[1]) === 1) {
                continue;
            }

            $keys[$key] = ['group' => $parts[0], 'property' => $parts[1], 'list' => $isList];
        }

        return $keys;
    }

    private function rulesFor(string $key): string
    {
        $allowed = $this->allowed ?? config(Catalog::class)->settings;

        return trim((string) ($allowed[$key] ?? $allowed[$key . '[]'] ?? ''));
    }

    /**
     * Class => property => true of the settings stored in the database
     * (not the shop-wide ones of a context).
     *
     * @return array<string, array<string, true>>
     */
    private function storedKeys(): array
    {
        $config = config('Settings')->database;
        $groups = array_values(array_unique(array_map(fn (array $key): string => $this->className($key['group']), $this->allowedKeys())));

        if ($groups === []) {
            return [];
        }

        $rows = Database::connect($config['group'] ?? null)
            ->table($config['table'] ?? 'settings')
            ->select('class, key')
            ->whereIn('class', $groups)
            ->where('context')
            ->get()
            ->getResultArray();

        $stored = [];

        foreach ($rows as $row) {
            $stored[(string) $row['class']][(string) $row['key']] = true;
        }

        return $stored;
    }

    /**
     * Context => class => property => true of the values stored for
     * another language (context `lang:<locale>`).
     *
     * @return array<string, array<string, array<string, true>>>
     */
    private function storedTranslationKeys(): array
    {
        $config = config('Settings')->database;
        $groups = array_values(array_unique(array_map(fn (array $key): string => $this->className($key['group']), $this->allowedKeys())));

        if ($groups === []) {
            return [];
        }

        $rows = Database::connect($config['group'] ?? null)
            ->table($config['table'] ?? 'settings')
            ->select('class, key, context')
            ->whereIn('class', $groups)
            ->like('context', self::LANGUAGE_CONTEXT, 'after')
            ->get()
            ->getResultArray();

        $stored = [];

        foreach ($rows as $row) {
            $context = (string) $row['context'];

            if (preg_match(self::LOCALE_PATTERN, substr($context, strlen(self::LANGUAGE_CONTEXT))) === 1) {
                $stored[$context][(string) $row['class']][(string) $row['key']] = true;
            }
        }

        return $stored;
    }

    /**
     * The class codeigniter4/settings stores a group under: the config
     * class it resolves to, else the name itself.
     */
    private function className(string $group): string
    {
        $config = Factories::config($group);

        return $config === null ? $group : $config::class;
    }

    private static function isScalarList(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        return array_all($value, static fn ($item) => is_scalar($item));
    }
}
