<?php

/**
 * @var \IgniterShop\Shipping\Entities\ShippingMethod|null $method
 * @var string                                        $title
 * @var array<string, mixed>                          $form
 * @var array<string, string>                         $errors
 * @var list<string>                                  $locales default first
 * @var array<string, string>                         $drivers code => label
 * @var string                                        $action
 */
$defaultLocale = $locales[0];

$field = static function (string $name, string $type = 'text', ?string $hint = null, bool $required = false) use ($form, $errors): string {
    $id      = 'field-' . str_replace('_', '-', $name);
    $error   = $errors[$name] ?? null;
    $example = lang('Shipping.admin.placeholders.' . $name);
    $example = $example === 'Shipping.admin.placeholders.' . $name ? '' : ' placeholder="' . esc($example, 'attr') . '"';

    return '<div class="mb-3">'
        . '<label class="form-label' . ($required ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc(lang('Shipping.admin.fields.' . $name)) . '</label>'
        . '<input type="' . esc($type, 'attr') . '" class="form-control' . ($error === null ? '' : ' is-invalid') . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . field_aria($id, $hint !== null, $error !== null) . ' value="' . esc((string) ($form[$name] ?? ''), 'attr') . '"' . $example . ($type === 'number' ? ' min="0"' : '') . '>'
        . ($hint === null ? '' : '<small class="form-hint" id="' . esc($id . '-hint', 'attr') . '">' . esc($hint) . '</small>')
        . ($error === null ? '' : '<div class="invalid-feedback d-block" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>')
        . '</div>';
};

// Name and description of one locale, for its language tab
$pane = static function (string $locale) use ($form, $errors, $defaultLocale): string {
    $html = '';

    foreach (['name', 'description'] as $translated) {
        $id          = 'translations-' . $locale . '-' . $translated;
        $name        = 'translations[' . $locale . '][' . $translated . ']';
        $value       = (string) ($form['translations'][$locale][$translated] ?? '');
        $error       = $errors['translations.' . $locale . '.' . $translated] ?? null;
        $invalid     = $error === null ? '' : ' is-invalid';
        $aria        = field_aria($id, false, $error !== null);
        $placeholder = esc(lang('Shipping.admin.placeholders.' . $translated), 'attr');

        $html .= '<div class="mb-3">'
            . '<label class="form-label' . ($translated === 'name' && $locale === $defaultLocale ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc(lang('Shipping.admin.fields.' . $translated)) . '</label>'
            . ($translated === 'description'
                ? '<textarea class="form-control' . $invalid . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . $aria . ' rows="3" placeholder="' . $placeholder . '">' . esc($value) . '</textarea>'
                : '<input type="text" class="form-control' . $invalid . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"' . $aria . ' value="' . esc($value, 'attr') . '" placeholder="' . $placeholder . '">')
            . ($error === null ? '' : '<div class="invalid-feedback d-block" id="' . esc($id . '-error', 'attr') . '">' . esc($error) . '</div>')
            . '</div>';
    }

    return $html;
};

$filled  = array_values(array_filter($locales, static fn (string $locale): bool => implode('', $form['translations'][$locale] ?? []) !== ''));
$invalid = array_values(array_filter($locales, static fn (string $locale): bool => array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'translations.' . $locale . '.')) !== []));

// The advanced part opens when one of its fields has an error
$advancedOpen = array_intersect_key($errors, array_flip(['code', 'driver', 'position', 'min_order', 'max_order', 'max_weight_kg', 'countries', 'tracking_url'])) !== [];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-shipping-methods'); ?>"><?= lang('Shipping.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc($title); ?></h2>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Shipping.admin.formHasErrors'); ?></h4>
                <ul class="mb-0">
                    <?php foreach ($errors as $message): ?>
                        <li><?= esc($message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= esc($action, 'attr'); ?>" novalidate>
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
                        <div class="card-header">
                            <h3 class="card-title"><?= lang('Shipping.admin.price'); ?></h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6"><?= $field('price', 'text', lang('Shipping.admin.hints.price'), true); ?></div>
                                <div class="col-md-6"><?= $field('free_from', 'text', lang('Shipping.admin.hints.freeFrom')); ?></div>
                            </div>
                            <details class="form-advanced mb-0"<?= $advancedOpen ? ' open' : ''; ?>>
                                <summary><?= lang('App.form.advanced'); ?> <span class="text-secondary small fw-normal"><?= lang('App.form.advancedHint'); ?></span></summary>
                                <div class="form-advanced-body">
                                    <h4><?= lang('Shipping.admin.constraints'); ?></h4>
                                    <p class="text-secondary"><?= lang('Shipping.admin.hints.constraints'); ?></p>
                                    <div class="row">
                                        <div class="col-md-6"><?= $field('min_order', 'text', lang('Shipping.admin.hints.orderValue')); ?></div>
                                        <div class="col-md-6"><?= $field('max_order', 'text', lang('Shipping.admin.hints.orderValue')); ?></div>
                                        <div class="col-md-6"><?= $field('max_weight_kg', 'text', lang('Shipping.admin.hints.weight')); ?></div>
                                        <div class="col-md-6"><?= $field('countries', 'text', lang('Shipping.admin.hints.countries')); ?></div>
                                    </div>
                                    <h4><?= lang('Shipping.admin.tracking'); ?></h4>
                                    <?= $field('tracking_url', 'text', lang('Shipping.admin.hints.trackingUrl')); ?>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label" for="field-code"><?= lang('Shipping.admin.fields.code'); ?></label>
                                                <?php if ($method === null): ?>
                                                    <input type="text" class="form-control<?= isset($errors['code']) ? ' is-invalid' : ''; ?>" id="field-code" name="code"<?= field_aria('field-code', true, isset($errors['code'])); ?> value="<?= esc((string) ($form['code'] ?? ''), 'attr'); ?>" placeholder="<?= esc(lang('Shipping.admin.placeholders.code'), 'attr'); ?>">
                                                    <small class="form-hint" id="field-code-hint"><?= lang('Shipping.admin.hints.code'); ?></small>
                                                    <?php if (isset($errors['code'])): ?>
                                                        <div class="invalid-feedback d-block" id="field-code-error"><?= esc($errors['code']); ?></div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <div id="field-code"><code><?= esc($method->code); ?></code></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label required" for="field-driver"><?= lang('Shipping.admin.fields.driver'); ?></label>
                                                <?php if ($method !== null && ! array_key_exists($method->driverCode(), $drivers)): ?>
                                                    <?php // Not a registered driver: kept as it is, never swapped for another driver. ?>
                                                    <input type="text" class="form-control" id="field-driver" value="<?= esc($method->driverCode(), 'attr'); ?>" disabled aria-describedby="field-driver-hint">
                                                    <input type="hidden" name="driver" value="<?= esc($method->driverCode(), 'attr'); ?>">
                                                    <small class="form-hint" id="field-driver-hint"><?= lang('Shipping.admin.driverNotAllowed'); ?></small>
                                                <?php else: ?>
                                                    <select class="form-select<?= isset($errors['driver']) ? ' is-invalid' : ''; ?>" id="field-driver" name="driver"<?= field_aria('field-driver', false, isset($errors['driver'])); ?>>
                                                        <?php foreach ($drivers as $code => $label): ?>
                                                            <option value="<?= esc($code, 'attr'); ?>"<?= ($form['driver'] ?? '') === $code ? ' selected' : ''; ?>><?= esc($label); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php endif; ?>
                                                <?php if (isset($errors['driver'])): ?>
                                                    <div class="invalid-feedback d-block" id="field-driver-error"><?= esc($errors['driver']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-6"><?= $field('position', 'number'); ?></div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-body">
                            <input type="hidden" name="is_active" value="0">
                            <label class="form-check form-switch mb-0">
                                <input type="checkbox" class="form-check-input" id="field-is-active" name="is_active" value="1"<?= ($form['is_active'] ?? '0') === '1' ? ' checked' : ''; ?>>
                                <span class="form-check-label"><?= lang('Shipping.admin.fields.is_active'); ?></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Shipping.admin.save'); ?></button>
                <a href="<?= url_to('admin-shipping-methods'); ?>" class="btn btn-link"><?= lang('Shipping.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
