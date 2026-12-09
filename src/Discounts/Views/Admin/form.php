<?php

use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;

/**
 * The discount form (public/assets/js/discount-form.js shows only the
 * fields the chosen type and scope use; categories and products are
 * chosen with the catalog's searchable picker, categoryPicker).
 *
 * @var \IgniterShop\Discounts\Entities\Discount|null                                                                                    $discount
 * @var string                                                                                                                       $title
 * @var array<string, mixed>                                                                                                         $form
 * @var array<string, string>                                                                                                        $errors
 * @var list<string>                                                                                                                 $locales    default first
 * @var list<array{id: int, name: string, depth: int, path: string}>                                                                 $categories in tree order
 * @var array<int, string>                                                                                                           $products   id => name
 * @var array{uses: int, released: int, goods_gross: int, shipping_gross: int}|null                                                  $stats
 * @var list<array{order_id: int, number: string, placed_at: string, amount_gross: int, shipping_gross: int, released: bool}> $recent
 * @var string                                                                                                                       $action
 */
$defaultLocale = $locales[0];
$field         = static function (string $name, string $label, string $type = 'text', string $hint = '', string $attributes = '') use ($form, $errors): string {
    $id      = 'discount-' . str_replace('_', '-', $name);
    $error   = $errors[$name] ?? null;
    $example = lang('Discounts.admin.placeholders.' . $name);
    $example = $example === 'Discounts.admin.placeholders.' . $name ? '' : ' placeholder="' . esc($example, 'attr') . '"';

    return '<div class="mb-3"><label class="form-label" for="' . esc($id, 'attr') . '">' . esc($label) . '</label>'
        . '<input type="' . esc($type, 'attr') . '" class="form-control' . ($error === null ? '' : ' is-invalid') . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . field_aria($id, $hint !== '', $error !== null) . ' value="' . esc((string) ($form[$name] ?? ''), 'attr') . '"' . $example . ' ' . $attributes . '>'
        . ($hint !== '' ? '<div class="form-hint" id="' . esc($id . '-hint', 'attr') . '">' . esc($hint) . '</div>' : '')
        . ($error !== null ? '<div class="invalid-feedback d-block" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>' : '')
        . '</div>';
};
$flag = static fn (string $name): string => ($form[$name] ?? '0') === '1' ? ' checked' : '';

// The name of one locale, for its language tab
$pane = static function (string $locale) use ($form, $errors, $defaultLocale): string {
    $id    = 'discount-name-' . $locale;
    $error = $errors['names.' . $locale] ?? null;

    return '<div class="mb-3">'
        . '<label class="form-label' . ($locale === $defaultLocale ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc(lang('Discounts.admin.fields.name')) . '</label>'
        . '<input type="text" class="form-control' . ($error === null ? '' : ' is-invalid') . '" id="' . esc($id, 'attr') . '" name="names[' . esc($locale, 'attr') . ']"' . field_aria($id, false, $error !== null) . ' value="' . esc((string) ($form['names'][$locale] ?? ''), 'attr') . '" placeholder="' . esc(lang('Discounts.admin.placeholders.name'), 'attr') . '" maxlength="100">'
        . ($error === null ? '' : '<div class="invalid-feedback d-block" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>')
        . '</div>';
};
$filled  = array_values(array_filter($locales, static fn (string $locale): bool => (string) ($form['names'][$locale] ?? '') !== ''));
$invalid = array_values(array_filter($locales, static fn (string $locale): bool => isset($errors['names.' . $locale])));

// The searchable checkbox list of one scope (categoryPicker in category-tree.js)
$picker = static function (string $name, string $label, array $rows, string $search, string $empty) use ($form, $errors): string {
    $selected = is_array($form[$name] ?? null) ? $form[$name] : [];
    $error    = $errors[$name] ?? null;
    $errorId  = 'discount-' . $name . '-error';
    $html     = '<div class="d-flex align-items-center mb-2">'
        . '<span class="form-label mb-0">' . esc($label) . '</span>'
        . '<span class="ms-2 text-secondary small" x-text="countLabel" data-label="' . esc(lang('Discounts.admin.picker.chosen'), 'attr') . '" hidden x-bind:hidden="false"></span>'
        . '</div>';

    if ($rows === []) {
        return $html . '<p class="text-secondary">' . esc($empty) . '</p>';
    }

    $html .= '<div class="d-flex gap-2 mb-2" hidden x-bind:hidden="false">'
        . '<input type="search" class="form-control form-control-sm" x-on:input="filter($event)" placeholder="' . esc($search, 'attr') . '" aria-label="' . esc($search, 'attr') . '">'
        . '<label class="form-check form-switch m-0 text-nowrap small align-self-center">'
        . '<input class="form-check-input" type="checkbox" x-on:change="onlyChosen($event)">'
        . '<span class="form-check-label">' . esc(lang('Discounts.admin.picker.onlyChosen')) . '</span>'
        . '</label></div>'
        . '<div class="category-picker-list">';

    foreach ($rows as $row) {
        $id    = (string) $row['id'];
        $html .= '<div class="category-pick category-pick-depth-' . min(5, $row['depth']) . '" data-path="' . esc($row['path'], 'attr') . '">'
            . '<label class="form-check mb-1">'
            . '<input class="form-check-input" type="checkbox" name="' . esc($name, 'attr') . '[]" value="' . esc($id, 'attr') . '"' . field_aria('discount-' . $name, false, $error !== null) . ' x-on:change="count()"' . (in_array($id, $selected, true) ? ' checked' : '') . '>'
            . '<span class="form-check-label" title="' . esc($row['path'], 'attr') . '">' . esc($row['name']) . '</span>'
            . '</label></div>';
    }

    return $html . '<p class="text-secondary small mb-0" x-ref="noMatch" hidden>' . esc(lang('Discounts.admin.picker.noMatch')) . '</p></div>'
        . ($error === null ? '' : '<div class="invalid-feedback d-block" id="' . esc($errorId, 'attr') . '">' . esc($error) . '</div>');
};
$productRows = [];

foreach ($products as $productId => $productName) {
    $productRows[] = ['id' => $productId, 'name' => $productName, 'depth' => 0, 'path' => $productName];
}

// The conditions are optional; they open when one of them has an error
$conditionsOpen = array_intersect_key($errors, array_flip(['min_goods', 'starts_at', 'ends_at', 'usage_limit', 'usage_limit_per_customer'])) !== [];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="page-pretitle"><a href="<?= url_to('admin-discounts'); ?>"><?= lang('Discounts.admin.title'); ?></a></div>
        <h2 class="page-title"><?= esc($title); ?></h2>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []) : ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    <?php foreach ($errors as $error) : ?>
                        <li><?= esc($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate x-data="discountForm">
            <?= csrf_field(); ?>
            <div class="row">
                <div class="col-lg-8">
                    <?= view('IgniterShop\Core\Views\Admin\translation_tabs', [
                        'locales' => $locales,
                        'labels'  => array_combine($locales, array_map(static fn (string $locale): string => \IgniterShop\Core\Libraries\LanguageNames::name($locale), $locales)),
                        'panes'   => array_combine($locales, array_map($pane, $locales)),
                        'filled'  => $filled,
                        'invalid' => $invalid,
                    ], ['saveData' => false]); ?>

                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Discounts.admin.sections.basics'); ?></h3></div>
                        <div class="card-body">
                            <?= $field('code', lang('Discounts.admin.fields.code'), 'text', lang('Discounts.admin.hints.code'), 'maxlength="64" autocomplete="off" spellcheck="false"'); ?>
                            <div class="mb-3">
                                <label class="form-label required" for="discount-type"><?= lang('Discounts.admin.fields.type'); ?></label>
                                <select class="form-select" id="discount-type" name="type" x-on:change="setType($event)">
                                    <?php foreach (DiscountType::cases() as $case) : ?>
                                        <option value="<?= esc($case->value, 'attr'); ?>"<?= ($form['type'] ?? '') === $case->value ? ' selected' : ''; ?>><?= esc($case->label()); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row">
                                <div class="col-md-6" x-show="isType('percentage')"><?= $field('percent', lang('Discounts.admin.fields.percent'), 'text', '', 'inputmode="decimal"'); ?></div>
                                <div class="col-md-6" x-show="isType('fixed_amount')"><?= $field('amount', lang('Discounts.admin.fields.amount') . ' (' . currency_symbol() . ')', 'text', '', 'inputmode="decimal"'); ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title"><?= lang('Discounts.admin.sections.scope'); ?></h3></div>
                        <div class="card-body">
                            <div class="mb-3">
                                <?php foreach (DiscountScope::cases() as $case) : ?>
                                    <label class="form-check">
                                        <input class="form-check-input" type="radio" name="scope" aria-describedby="discount-scope-hint" value="<?= esc($case->value, 'attr'); ?>" x-on:change="setScope($event)"<?= ($form['scope'] ?? '') === $case->value ? ' checked' : ''; ?>>
                                        <span class="form-check-label"><?= esc($case->label()); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <div class="form-hint" id="discount-scope-hint"><?= lang('Discounts.admin.hints.scope'); ?></div>
                            </div>
                            <div class="mb-3 category-picker" x-data="categoryPicker" x-show="isScope('categories')">
                                <?= $picker('category_ids', lang('Discounts.admin.fields.categories'), $categories, lang('Discounts.admin.picker.searchCategories'), lang('Discounts.admin.picker.noCategories')); ?>
                            </div>
                            <div class="mb-3 category-picker" x-data="categoryPicker" x-show="isScope('products')">
                                <?= $picker('product_ids', lang('Discounts.admin.fields.products'), $productRows, lang('Discounts.admin.picker.searchProducts'), lang('Discounts.admin.picker.noProducts')); ?>
                            </div>
                            <details class="form-advanced mb-0"<?= $conditionsOpen ? ' open' : ''; ?>>
                                <summary><?= lang('Discounts.admin.sections.conditions'); ?> <span class="text-secondary small fw-normal"><?= lang('App.form.advancedHint'); ?></span></summary>
                                <div class="form-advanced-body">
                                    <?= $field('min_goods', lang('Discounts.admin.fields.min_goods') . ' (' . currency_symbol() . ')', 'text', lang('Discounts.admin.hints.min_goods'), 'inputmode="decimal"'); ?>
                                    <div class="row">
                                        <div class="col-md-6"><?= $field('starts_at', lang('Discounts.admin.fields.starts_at'), 'datetime-local'); ?></div>
                                        <div class="col-md-6"><?= $field('ends_at', lang('Discounts.admin.fields.ends_at'), 'datetime-local'); ?></div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6"><?= $field('usage_limit', lang('Discounts.admin.fields.usage_limit'), 'number', '', 'min="1" step="1"'); ?></div>
                                        <div class="col-md-6"><?= $field('usage_limit_per_customer', lang('Discounts.admin.fields.usage_limit_per_customer'), 'number', lang('Discounts.admin.hints.perCustomer'), 'min="1" step="1"'); ?></div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-check">
                                            <input class="form-check-input" type="checkbox" name="first_order_only" value="1"<?= $flag('first_order_only'); ?>>
                                            <span class="form-check-label"><?= lang('Discounts.admin.fields.first_order_only'); ?></span>
                                        </label>
                                        <label class="form-check">
                                            <input class="form-check-input" type="checkbox" name="logged_in_only" value="1"<?= $flag('logged_in_only'); ?>>
                                            <span class="form-check-label"><?= lang('Discounts.admin.fields.logged_in_only'); ?></span>
                                        </label>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-body">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" aria-describedby="discount-stacking-hint"<?= $flag('is_active'); ?>>
                                <span class="form-check-label"><?= lang('Discounts.admin.fields.is_active'); ?></span>
                            </label>
                            <p class="form-hint mb-0" id="discount-stacking-hint"><?= lang('Discounts.admin.hints.stacking'); ?></p>
                        </div>
                    </div>

                    <?php if ($stats !== null) : ?>
                        <div class="card mb-3" data-discount-stats>
                            <div class="card-header"><h3 class="card-title"><?= lang('Discounts.admin.stats.title'); ?></h3></div>
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-7"><?= lang('Discounts.admin.stats.uses'); ?></dt><dd class="col-5 text-end"><?= esc((string) $stats['uses']); ?></dd>
                                    <dt class="col-7"><?= lang('Discounts.admin.stats.goods'); ?></dt><dd class="col-5 text-end"><?= esc(format_money($stats['goods_gross'])); ?></dd>
                                    <dt class="col-7"><?= lang('Discounts.admin.stats.shipping'); ?></dt><dd class="col-5 text-end"><?= esc(format_money($stats['shipping_gross'])); ?></dd>
                                </dl>
                                <?php if ($stats['released'] > 0) : ?>
                                    <p class="text-secondary small mt-2 mb-0"><?= esc(lang('Discounts.admin.stats.released', [$stats['released']])); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if ($recent === []) : ?>
                                <div class="card-body border-top text-secondary"><?= lang('Discounts.admin.stats.none'); ?></div>
                            <?php else : ?>
                                <div class="table-responsive">
                                    <table class="table table-sm card-table">
                                        <thead><tr><th><?= lang('Discounts.admin.stats.order'); ?></th><th class="text-end"><?= lang('Discounts.admin.stats.amount'); ?></th></tr></thead>
                                        <tbody>
                                            <?php foreach ($recent as $use) : ?>
                                                <tr>
                                                    <td>
                                                        <a href="<?= url_to('admin-order-show', $use['order_id']); ?>"><?= esc($use['number']); ?></a>
                                                        <?php if ($use['released']) : ?><span class="text-secondary">(<?= lang('Discounts.admin.stats.cancelled'); ?>)</span><?php endif; ?>
                                                    </td>
                                                    <td class="text-end"><?= esc(format_money($use['amount_gross'] + $use['shipping_gross'])); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $discount === null ? lang('Discounts.admin.create') : lang('Discounts.admin.save'); ?></button>
                <a href="<?= url_to('admin-discounts'); ?>" class="btn btn-link"><?= lang('Discounts.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
