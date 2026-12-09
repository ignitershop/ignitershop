<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Languages\Services\ShopLanguages;
use IgniterShop\Settings\Services\VatMode;
use IgniterShop\Tax\Data\TaxClassSummary;
use IgniterShop\Tax\Exceptions\TaxClassValidationException;
use IgniterShop\Tax\Services\TaxClassAdmin;

/**
 * Tax classes and their rates: the list, a new class, the page of a class
 * (names per language, its dated rates, a new rate from a day on, planned
 * rates corrected or removed) and deleting a class nothing uses.
 *
 * The rates part of a class page works in place: its forms post with htmx
 * and get the rates card back; without htmx they answer with a redirect.
 */
class TaxClassController extends BaseController
{
    private const string VIEWS = 'IgniterShop\Tax\Views\Admin\\';

    /**
     * @var list<string>
     */
    protected $helpers = ['form', 'format'];

    public function index(): string
    {
        return view(self::VIEWS . 'index', [
            'classes'  => (new TaxClassAdmin())->all(),
            'vatPayer' => (new VatMode())->isVatPayer(),
        ]);
    }

    public function new(): string
    {
        return $this->newForm([
            'code'       => '',
            'rate'       => '',
            'valid_from' => '',
            'names'      => array_fill_keys($this->locales(), ''),
        ]);
    }

    public function create(): RedirectResponse|string
    {
        $form = [
            'code'       => $this->posted('code'),
            'rate'       => $this->posted('rate'),
            'valid_from' => $this->posted('valid_from'),
            'names'      => $this->postedNames(),
        ];

        try {
            $code = (new TaxClassAdmin())->create(['code' => $form['code'], 'rate' => $form['rate'], 'valid_from' => $form['valid_from']], $form['names']);
        } catch (TaxClassValidationException $e) {
            return $this->newForm($form, $e->getErrors());
        }

        return redirect()->to(url_to('admin-tax-class', $code))->with('message', lang('Tax.admin.created'));
    }

    public function show(string $code): string
    {
        return $this->page($this->findClass($code));
    }

    /**
     * POST admin/tax-classes/{code}: the names.
     */
    public function update(string $code): RedirectResponse|string
    {
        $class = $this->findClass($code);
        $names = $this->postedNames();

        try {
            (new TaxClassAdmin())->rename($class, $names);
        } catch (TaxClassValidationException $e) {
            return $this->page($class, ['names' => $names], $e->getErrors());
        }

        return redirect()->to(url_to('admin-tax-class', $code))->with('message', lang('Tax.admin.updated'));
    }

    /**
     * POST admin/tax-classes/{code}/rates: a new rate from a day on.
     */
    public function changeRate(string $code): RedirectResponse|string
    {
        $class = $this->findClass($code);
        $form  = ['rate' => $this->posted('rate'), 'valid_from' => $this->posted('valid_from')];

        try {
            (new TaxClassAdmin())->changeRate($class, $form['rate'], $form['valid_from']);
        } catch (TaxClassValidationException $e) {
            return $this->ratesRefused($class, ['change' => $form], $e->getErrors());
        }

        return $this->ratesChanged($code, lang('Tax.admin.rateChanged'));
    }

    /**
     * POST admin/tax-classes/{code}/rates/{id}: a planned rate corrected.
     */
    public function correctRate(string $code, int $id): RedirectResponse|string
    {
        $class = $this->findClass($code);
        $form  = ['rate' => $this->posted('rate'), 'valid_from' => $this->posted('valid_from')];

        try {
            (new TaxClassAdmin())->correctRate($class, $id, $form['rate'], $form['valid_from']);
        } catch (TaxClassValidationException $e) {
            return $this->ratesRefused($class, ['planned' => [$id => $form]], $e->getErrors(), $id);
        }

        return $this->ratesChanged($code, lang('Tax.admin.rateCorrected'));
    }

    /**
     * POST admin/tax-classes/{code}/rates/{id}/delete: a planned rate removed.
     */
    public function removeRate(string $code, int $id): RedirectResponse|string
    {
        $class = $this->findClass($code);

        try {
            (new TaxClassAdmin())->removeRate($class, $id);
        } catch (TaxClassValidationException $e) {
            return $this->ratesRefused($class, [], $e->getErrors(), $id);
        }

        return $this->ratesChanged($code, lang('Tax.admin.rateRemoved'));
    }

    /**
     * POST admin/tax-classes/{code}/delete
     */
    public function delete(string $code): RedirectResponse
    {
        $class = $this->findClass($code);

        try {
            (new TaxClassAdmin())->delete($class);
        } catch (TaxClassValidationException $e) {
            return redirect()->to(url_to('admin-tax-class', $code))->with('error', $e->getMessage());
        }

        return redirect()->to(url_to('admin-tax-classes'))->with('message', lang('Tax.admin.deleted', [$class->label]));
    }

    /**
     * The answer to a change of the rates that went through: the fresh
     * rates card for htmx, a redirect otherwise.
     */
    private function ratesChanged(string $code, string $message): RedirectResponse|string
    {
        if (! $this->wantsFragment()) {
            return redirect()->to(url_to('admin-tax-class', $code))->with('message', $message);
        }

        return view(self::VIEWS . '_rates', $this->ratesData($this->findClass($code)))
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success', 'message' => $message]);
    }

    /**
     * The answer to a refused change: the rates card (or the whole page
     * without htmx) with what was typed and the errors.
     *
     * @param array{change?: array<string, string>, planned?: array<int, array<string, string>>} $form
     * @param array<string, string>                                                              $errors
     * @param int|null                                                                           $plannedId the planned rate the errors belong to; null: the new rate form
     */
    private function ratesRefused(TaxClassSummary $class, array $form, array $errors, ?int $plannedId = null): string
    {
        if (! $this->wantsFragment()) {
            return $this->page($class, $form, $errors, $plannedId);
        }

        return view(self::VIEWS . '_rates', $this->ratesData($class, $form, $errors, $plannedId))
            . view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'danger', 'message' => implode(' ', $errors)]);
    }

    /**
     * @param array{names?: array<string, string>, change?: array<string, string>, planned?: array<int, array<string, string>>} $form
     * @param array<string, string>                                                                                             $errors
     */
    private function page(TaxClassSummary $class, array $form = [], array $errors = [], ?int $plannedId = null): string
    {
        $names = [];

        foreach ($this->locales() as $locale) {
            $names[$locale] = $form['names'][$locale] ?? $class->first()->nameIn($locale);
        }

        return view(self::VIEWS . 'show', [
            ...$this->ratesData($class, $form, $errors, $plannedId),
            'names'         => $names,
            'locales'       => $this->locales(),
            'nameErrors'    => array_filter($errors, static fn (string $field): bool => str_starts_with($field, 'names.'), ARRAY_FILTER_USE_KEY),
            'deleteBlocker' => (new TaxClassAdmin())->deleteBlocker($class),
        ]);
    }

    /**
     * What the rates card shows: the dated rates, a form per planned rate
     * and the form for a new rate.
     *
     * @param array{names?: array<string, string>, change?: array<string, string>, planned?: array<int, array<string, string>>} $form
     * @param array<string, string>                                                                                             $errors
     *
     * @return array<string, mixed>
     */
    private function ratesData(TaxClassSummary $class, array $form = [], array $errors = [], ?int $plannedId = null): array
    {
        $rateErrors = array_filter($errors, static fn (string $field): bool => ! str_starts_with($field, 'names.'), ARRAY_FILTER_USE_KEY);
        $planned    = [];

        foreach ($class->upcoming as $period) {
            $planned[] = [
                'period' => $period,
                'form'   => $form['planned'][$period->id] ?? ['rate' => $period->rateLabel(), 'valid_from' => $period->valid_from],
                'errors' => $plannedId === $period->id ? $rateErrors : [],
            ];
        }

        return [
            'class'        => $class,
            'planned'      => $planned,
            'change'       => $form['change'] ?? ['rate' => '', 'valid_from' => ''],
            'changeErrors' => $plannedId === null ? $rateErrors : [],
            'today'        => TaxClassAdmin::today(),
        ];
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function newForm(array $form, array $errors = []): string
    {
        return view(self::VIEWS . 'form', [
            'form'    => $form,
            'errors'  => $errors,
            'locales' => $this->locales(),
            'today'   => TaxClassAdmin::today(),
        ]);
    }

    private function posted(string $field): string
    {
        $value = $this->request->getPost($field);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The names typed for the shop's enabled languages: locale => name.
     *
     * @return array<string, string>
     */
    private function postedNames(): array
    {
        $posted = $this->request->getPost('names');
        $names  = [];

        foreach ($this->locales() as $locale) {
            $value          = is_array($posted) ? ($posted[$locale] ?? '') : '';
            $names[$locale] = is_string($value) ? trim($value) : '';
        }

        return $names;
    }

    /**
     * The shop's enabled languages, the default one first.
     *
     * @return list<string>
     */
    private function locales(): array
    {
        return (new ShopLanguages())->enabled();
    }

    private function findClass(string $code): TaxClassSummary
    {
        $class = preg_match(TaxClassAdmin::CODE_PATTERN, $code) === 1 ? (new TaxClassAdmin())->find($code) : null;

        if ($class === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $class;
    }
}
