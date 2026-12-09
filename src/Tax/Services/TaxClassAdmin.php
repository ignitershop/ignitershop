<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Services;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Tax\Data\RatePlan;
use IgniterShop\Tax\Data\TaxClassSummary;
use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;
use IgniterShop\Tax\Entities\TaxClass;
use IgniterShop\Tax\Exceptions\TaxClassValidationException;
use IgniterShop\Tax\Libraries\RateSchedule;
use IgniterShop\Tax\Libraries\TaxClassUsage;
use IgniterShop\Tax\Libraries\VatCalculator;
use IgniterShop\Tax\Models\TaxClassModel;
use IgniterShop\Tax\Models\TaxClassTranslationModel;
use InvalidArgumentException;
use Throwable;

/**
 * Tax classes for the admin: creating a class, naming it per language,
 * changing its rate from a day on and removing what is safe to remove.
 *
 * A class is the rows of tax_classes with one `code`, one row per dated
 * rate. What a change of rate does to those rows is worked out by
 * RateSchedule; this service checks the input, writes the plan in one
 * transaction through the models (so the Audit domain logs each row) and
 * refuses what would break something:
 *
 * - a rate that is or was in force is never edited or removed;
 * - a class a product or a price quote points at is not deleted, and
 *   neither is `standard`, which new products get.
 *
 * @internal
 */
final readonly class TaxClassAdmin
{
    /**
     * Codes that would clash with the routes of the admin screen.
     */
    public const array RESERVED_CODES = ['new'];

    public const string CODE_PATTERN = '/\A[a-z][a-z0-9_]*\z/';
    public const int CODE_LENGTH     = 32;
    public const int NAME_LENGTH     = 64;

    private TaxClassModel $classes;
    private TaxClassTranslationModel $translations;
    private TaxClassUsage $usage;

    public function __construct(?TaxClassModel $classes = null, ?TaxClassTranslationModel $translations = null, ?TaxClassUsage $usage = null)
    {
        $this->classes      = $classes ?? model(TaxClassModel::class, false);
        $this->translations = $translations ?? model(TaxClassTranslationModel::class, false);
        $this->usage        = $usage ?? new TaxClassUsage();
    }

    /**
     * Every class, the highest rate in force first.
     *
     * @return list<TaxClassSummary>
     */
    public function all(): array
    {
        /** @var list<TaxClass> $rows */
        $rows   = $this->classes->orderBy('valid_from', 'ASC')->findAll();
        $byCode = [];

        foreach ($rows as $row) {
            $byCode[$row->code][] = $row;
        }

        $names     = $this->translations->namesByCode();
        $summaries = [];

        foreach ($byCode as $code => $periods) {
            $summaries[] = $this->summary((string) $code, $periods, $names[$code] ?? []);
        }

        usort($summaries, static fn (TaxClassSummary $a, TaxClassSummary $b): int => [self::basisPoints($b), $a->code] <=> [self::basisPoints($a), $b->code]);

        return $summaries;
    }

    public function find(string $code): ?TaxClassSummary
    {
        $periods = $this->classes->periodsOf($code);

        return $periods === [] ? null : $this->summary($code, $periods, $this->translations->namesFor($code));
    }

    /**
     * Whether every class has a rate of 0 % today (or none at all): the
     * state of a new shop without a country pack.
     */
    public function everyRateIsZero(): bool
    {
        return array_all($this->all(), static fn ($class) => ! ($class->current !== null && VatCalculator::toBasisPoints($class->current->rate) > 0));
    }

    /**
     * Why the class cannot be deleted, as a text for the admin; null when
     * it can.
     */
    public function deleteBlocker(TaxClassSummary $class): ?string
    {
        if ($class->code === TaxClassSeeder::STANDARD) {
            return lang('Tax.admin.validation.standard');
        }

        $used = $this->usage->count($this->ids($class));

        return $used > 0 ? lang('Tax.admin.validation.inUse', [$used]) : null;
    }

    /**
     * A new class with its first rate.
     *
     * @param array{code?: string, rate: string, valid_from?: string} $data  `code` empty: made from the name;
     *                                                                       `valid_from` empty: today
     * @param array<string, string>                                   $names locale => name; the default language is required
     *
     * @return string the code of the class
     *
     * @throws TaxClassValidationException
     */
    public function create(array $data, array $names): string
    {
        $default = config('App')->defaultLocale;
        $names   = $this->cleanNames($names);
        $name    = $names[$default] ?? '';
        $errors  = $this->nameErrors($names);
        $today   = self::today();

        $code = trim($data['code'] ?? '');
        $code = $code === '' && $name !== '' ? $this->codeFor($name) : $code;

        if ($code !== '' || $name !== '') {
            $errors += $this->codeErrors($code);
        }

        $rate = self::rate($data['rate']);

        if ($rate === null) {
            $errors['rate'] = lang('Tax.validation.rate');
        }

        $from = trim($data['valid_from'] ?? '');
        $from = $from === '' ? $today : $from;

        if (! self::isDate($from)) {
            $errors['valid_from'] = lang('Tax.admin.validation.date');
        } elseif ($from > $today) {
            // A class without a rate in force would stop every cart that
            // holds one of its products.
            $errors['valid_from'] = lang('Tax.admin.validation.firstInFuture');
        }

        if ($errors !== [] || $rate === null) {
            throw TaxClassValidationException::withErrors($errors);
        }

        $this->transaction(function () use ($code, $name, $rate, $from, $names): void {
            $id = $this->classes->insert(['code' => $code, 'name' => $name, 'rate' => $rate, 'valid_from' => $from, 'valid_to' => null]);

            if ($id === false) {
                throw TaxClassValidationException::withErrors($this->classes->errors());
            }

            $this->saveNames($code, (int) $id, $names, null);
        });

        return $code;
    }

    /**
     * The names of a class. A language left empty goes back to the name
     * the class came with (or to the default language).
     *
     * @param array<string, string> $names locale => name; the default language is required
     *
     * @throws TaxClassValidationException
     */
    public function rename(TaxClassSummary $class, array $names): void
    {
        $names  = $this->cleanNames($names);
        $errors = $this->nameErrors($names);

        if ($errors !== []) {
            throw TaxClassValidationException::withErrors($errors);
        }

        $this->transaction(function () use ($class, $names): void {
            $this->saveNames($class->code, (int) $class->first()->id, $names, $class->first());
        });
    }

    /**
     * A new rate from a day on: closes the period that day falls into and
     * opens a new one.
     *
     * @throws TaxClassValidationException
     */
    public function changeRate(TaxClassSummary $class, string $rate, string $from): void
    {
        [$rate, $from] = $this->rateAndDate($rate, $from);

        $this->write($class, $class->schedule->planChange($rate, $from, self::today()));
    }

    /**
     * Another rate or first day for a rate that has not started yet.
     *
     * @throws TaxClassValidationException
     */
    public function correctRate(TaxClassSummary $class, int $id, string $rate, string $from): void
    {
        [$rate, $from] = $this->rateAndDate($rate, $from);

        $this->write($class, $class->schedule->planCorrection($id, $rate, $from, self::today()));
    }

    /**
     * Removes a rate that has not started yet.
     *
     * @throws TaxClassValidationException
     */
    public function removeRate(TaxClassSummary $class, int $id): void
    {
        $plan = $class->schedule->planRemoval($id, self::today());

        if ($this->usage->count([$id]) > 0) {
            throw TaxClassValidationException::forField('class', 'periodInUse');
        }

        $this->write($class, $plan);
    }

    /**
     * Deletes a class nothing points at, with all its rates and names.
     *
     * @throws TaxClassValidationException when it is `standard` or still in use
     */
    public function delete(TaxClassSummary $class): void
    {
        $blocker = $this->deleteBlocker($class);

        if ($blocker !== null) {
            throw TaxClassValidationException::withErrors(['class' => $blocker]);
        }

        try {
            $this->transaction(function () use ($class): void {
                $this->classes->delete($this->ids($class));
                $this->translations->where('code', $class->code)->delete();
            });
        } catch (DatabaseException) {
            // Something started to use the class in the meantime.
            throw TaxClassValidationException::forField('class', 'inUse', [1]);
        }
    }

    /**
     * A free code made from a name: "Znížená sadzba" => `znizena_sadzba`.
     */
    public function codeFor(string $name): string
    {
        helper('text');

        $base = strtolower(convert_accented_characters($name));
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', $base), '_');
        $base = preg_match('/\A[a-z]/', $base) === 1 ? $base : 'class_' . $base;
        $base = rtrim(substr($base, 0, self::CODE_LENGTH - 4), '_');
        $code = $base;

        for ($suffix = 2; $this->isTaken($code) && $suffix < 1000; $suffix++) {
            $code = $base . '_' . $suffix;
        }

        return $code;
    }

    public static function today(): string
    {
        return Time::today()->toDateString();
    }

    /**
     * @param list<TaxClass>        $periods oldest first
     * @param array<string, string> $names
     */
    private function summary(string $code, array $periods, array $names): TaxClassSummary
    {
        foreach ($periods as $period) {
            $period->withNames($names);
        }

        $today    = self::today();
        $schedule = new RateSchedule($periods);
        $current  = $schedule->inForce($today);

        return new TaxClassSummary(
            $code,
            ($current ?? $schedule->periods()[0])->getLabel(),
            $current,
            $schedule->upcoming($today),
            array_reverse($schedule->periods()),
            $schedule,
        );
    }

    /**
     * Writes a plan, unless the rates would overlap afterwards.
     *
     * @throws TaxClassValidationException
     */
    private function write(TaxClassSummary $class, RatePlan $plan): void
    {
        // Rows written by hand may overlap already; a change must not add to it.
        if (! $class->schedule->hasOverlap() && $class->schedule->with($plan)->hasOverlap()) {
            throw TaxClassValidationException::forField('valid_from', 'overlap');
        }

        $this->transaction(function () use ($class, $plan): void {
            foreach ($plan->updates as $id => $values) {
                if ($this->classes->update($id, $values) === false) {
                    throw TaxClassValidationException::withErrors($this->classes->errors());
                }
            }

            if ($plan->delete !== null) {
                $this->classes->delete($plan->delete);
            }

            if ($plan->insert !== null) {
                $inserted = $this->classes->insert(['code' => $class->code, 'name' => $class->first()->name, ...$plan->insert]);

                if ($inserted === false) {
                    throw TaxClassValidationException::withErrors($this->classes->errors());
                }
            }
        });
    }

    /**
     * Writes the names typed for each language and logs what changed
     * against the class's first row.
     *
     * @param array<string, string> $names  locale => name, already trimmed
     * @param TaxClass|null         $seeded the class before, to tell a name it came with from one typed in
     *
     * @throws TaxClassValidationException
     */
    private function saveNames(string $code, int $subjectId, array $names, ?TaxClass $seeded): void
    {
        $existing = [];

        foreach ($this->translations->where('code', $code)->findAll() as $row) {
            $existing[(string) $row['locale']] = $row;
        }

        $changes = [];

        // Only the languages the form sent: a language switched off in the
        // shop keeps its name until it is switched on again.
        foreach (array_intersect(config('App')->supportedLocales, array_keys($names)) as $locale) {
            $name   = $names[$locale];
            $before = $existing[$locale] ?? null;

            if ($name === '') {
                if ($before !== null) {
                    $this->translations->delete($before['id']);
                    $changes['name (' . $locale . ')'] = ['from' => (string) $before['name'], 'to' => null];
                }

                continue;
            }

            // Untouched text of a seeded class stays a language key, so it
            // keeps following the language files.
            if ($before === null && $seeded !== null && $seeded->seededName($locale) === $name) {
                continue;
            }

            if ($before !== null && $before['name'] === $name) {
                continue;
            }

            $saved = $before === null
                ? $this->translations->insert(['code' => $code, 'locale' => $locale, 'name' => $name])
                : $this->translations->update($before['id'], ['name' => $name]);

            if ($saved === false) {
                throw TaxClassValidationException::withErrors($this->translations->errors());
            }

            $changes['name (' . $locale . ')'] = ['from' => $before === null ? null : (string) $before['name'], 'to' => $name];
        }

        if ($changes !== [] && $seeded !== null && AuditLogger::currentUserId() !== null) {
            (new AuditLogger())->log('tax_class.updated', 'tax_class', $subjectId, AuditLogger::redact($changes));
        }
    }

    /**
     * @param array<string, string> $names
     *
     * @return array<string, string> trimmed, strings only
     */
    private function cleanNames(array $names): array
    {
        $clean = [];

        foreach ($names as $locale => $name) {
            $clean[(string) $locale] = is_string($name) ? trim($name) : '';
        }

        return $clean;
    }

    /**
     * @param array<string, string> $names
     *
     * @return array<string, string> keyed like the form fields: names.<locale>
     */
    private function nameErrors(array $names): array
    {
        $default = config('App')->defaultLocale;
        $errors  = [];

        if (($names[$default] ?? '') === '') {
            $errors['names.' . $default] = lang('Tax.admin.validation.defaultName');
        }

        foreach ($names as $locale => $name) {
            if (mb_strlen($name) > self::NAME_LENGTH) {
                $errors['names.' . $locale] = lang('Tax.admin.validation.nameLength', [self::NAME_LENGTH]);
            }
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function codeErrors(string $code): array
    {
        if (strlen($code) > self::CODE_LENGTH || preg_match(self::CODE_PATTERN, $code) !== 1 || in_array($code, self::RESERVED_CODES, true)) {
            return ['code' => lang('Tax.validation.code')];
        }

        if ($this->isTaken($code)) {
            return ['code' => lang('Tax.admin.validation.codeTaken')];
        }

        return [];
    }

    private function isTaken(string $code): bool
    {
        return in_array($code, self::RESERVED_CODES, true)
            || $this->classes->builder()->where('code', $code)->countAllResults() > 0;
    }

    /**
     * @return array{string, string} the rate as stored and the day as Y-m-d
     *
     * @throws TaxClassValidationException
     */
    private function rateAndDate(string $rate, string $from): array
    {
        $errors = [];
        $rate   = self::rate($rate);
        $from   = trim($from);

        if ($rate === null) {
            $errors['rate'] = lang('Tax.validation.rate');
        }

        if (! self::isDate($from)) {
            $errors['valid_from'] = lang('Tax.admin.validation.date');
        }

        if ($errors !== [] || $rate === null) {
            throw TaxClassValidationException::withErrors($errors);
        }

        return [$rate, $from];
    }

    /**
     * @return list<int>
     */
    private function ids(TaxClassSummary $class): array
    {
        return array_map(static fn (TaxClass $period): int => (int) $period->id, $class->schedule->periods());
    }

    private static function basisPoints(TaxClassSummary $class): int
    {
        return $class->current === null ? -1 : VatCalculator::toBasisPoints($class->current->rate);
    }

    /**
     * The rate in the stored form ("20.00"), or null when it is not a rate.
     */
    private static function rate(string $rate): ?string
    {
        try {
            return VatCalculator::normaliseRate($rate);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function isDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /**
     * @param callable(): void $callback
     */
    private function transaction(callable $callback): void
    {
        $db = db_connect();
        $db->transException(true)->transBegin();

        try {
            $callback();
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            $db->transException(false);
        }
    }
}
