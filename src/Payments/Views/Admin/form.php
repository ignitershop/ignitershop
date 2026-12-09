<?php

/**
 * @var \IgniterShop\Payments\Entities\PaymentMethod|null $method
 * @var string                                       $title
 * @var array<string, mixed>                         $form
 * @var array<string, string>                        $errors
 * @var list<string>                                 $locales  default first
 * @var array<string, string>                        $drivers  code => label
 * @var array<string, string>                        $shipping shipping method code => name
 * @var string                                       $action
 */
$defaultLocale = $locales[0];
$allowed       = is_array($form['allowed_shipping_codes'] ?? null) ? $form['allowed_shipping_codes'] : [];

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
        $placeholder = esc(lang('Payments.admin.placeholders.' . $translated), 'attr');

        $html .= '<div class="mb-3">'
            . '<label class="form-label' . ($translated === 'name' && $locale === $defaultLocale ? ' required' : '') . '" for="' . esc($id, 'attr') . '">' . esc(lang('Payments.admin.fields.' . $translated)) . '</label>'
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
$advancedOpen = array_intersect_key($errors, array_flip(['code', 'driver', 'position'])) !== [];
?>
<?= $this->extend(config('Layouts')->admin); ?>

<?= $this->section('title'); ?><?= $title; // the layout escapes the title ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><a href="<?= url_to('admin-payment-methods'); ?>"><?= lang('Payments.admin.title'); ?></a></div>
                <h2 class="page-title"><?= esc($title); ?></h2>
            </div>
        </div>
    </div>
</div>
<div class="page-body">
    <div class="container-xl">
        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <h4 class="alert-title"><?= lang('Payments.admin.formHasErrors'); ?></h4>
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
                            <h3 class="card-title"><?= lang('Payments.admin.fields.allowed_shipping_codes'); ?></h3>
                        </div>
                        <div class="card-body">
                            <input type="hidden" name="restrict_shipping" value="0">
                            <label class="form-check mb-3">
                                <input type="checkbox" class="form-check-input" id="field-restrict-shipping" name="restrict_shipping" value="1"<?= ($form['restrict_shipping'] ?? '0') === '1' ? ' checked' : ''; ?>>
                                <span class="form-check-label"><?= lang('Payments.admin.restrictShipping'); ?></span>
                            </label>
                            <?php foreach ($shipping as $code => $name): ?>
                                <label class="form-check">
                                    <input type="checkbox" class="form-check-input" name="allowed_shipping_codes[]" value="<?= esc($code, 'attr'); ?>"<?= in_array($code, $allowed, true) ? ' checked' : ''; ?><?= field_aria('field-allowed-shipping', true, isset($errors['allowed_shipping_codes'])); ?>>
                                    <span class="form-check-label"><?= esc($name); ?> <code><?= esc($code); ?></code></span>
                                </label>
                            <?php endforeach; ?>
                            <small class="form-hint" id="field-allowed-shipping-hint"><?= lang('Payments.admin.hints.allowedShipping'); ?></small>
                            <?php if (isset($errors['allowed_shipping_codes'])): ?>
                                <div class="invalid-feedback d-block" id="field-allowed-shipping-error"><?= esc($errors['allowed_shipping_codes']); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label required" for="field-fee"><?= lang('Payments.admin.fields.fee'); ?></label>
                                <input type="text" class="form-control<?= isset($errors['fee']) ? ' is-invalid' : ''; ?>" id="field-fee" name="fee"<?= field_aria('field-fee', true, isset($errors['fee'])); ?> value="<?= esc((string) ($form['fee'] ?? ''), 'attr'); ?>" placeholder="<?= esc(lang('Payments.admin.placeholders.fee'), 'attr'); ?>">
                                <small class="form-hint" id="field-fee-hint"><?= lang('Payments.admin.hints.fee'); ?></small>
                                <?php if (isset($errors['fee'])): ?>
                                    <div class="invalid-feedback d-block" id="field-fee-error"><?= esc($errors['fee']); ?></div>
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="is_active" value="0">
                            <label class="form-check form-switch mb-3">
                                <input type="checkbox" class="form-check-input" id="field-is-active" name="is_active" value="1"<?= ($form['is_active'] ?? '0') === '1' ? ' checked' : ''; ?>>
                                <span class="form-check-label"><?= lang('Payments.admin.fields.is_active'); ?></span>
                            </label>
                            <details class="form-advanced mb-0"<?= $advancedOpen ? ' open' : ''; ?>>
                                <summary><?= lang('App.form.advanced'); ?> <span class="text-secondary small fw-normal"><?= lang('App.form.advancedHint'); ?></span></summary>
                                <div class="form-advanced-body">
                                    <div class="mb-3">
                                        <label class="form-label" for="field-code"><?= lang('Payments.admin.fields.code'); ?></label>
                                        <?php if ($method === null): ?>
                                            <input type="text" class="form-control<?= isset($errors['code']) ? ' is-invalid' : ''; ?>" id="field-code" name="code"<?= field_aria('field-code', true, isset($errors['code'])); ?> value="<?= esc((string) ($form['code'] ?? ''), 'attr'); ?>" placeholder="<?= esc(lang('Payments.admin.placeholders.code'), 'attr'); ?>">
                                            <small class="form-hint" id="field-code-hint"><?= lang('Payments.admin.hints.code'); ?></small>
                                            <?php if (isset($errors['code'])): ?>
                                                <div class="invalid-feedback d-block" id="field-code-error"><?= esc($errors['code']); ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div id="field-code"><code><?= esc($method->code); ?></code></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label required" for="field-driver"><?= lang('Payments.admin.fields.driver'); ?></label>
                                        <?php if ($method !== null && ! array_key_exists($method->driverCode(), $drivers)): ?>
                                            <?php // Not a registered driver: kept as it is, never swapped for another driver. ?>
                                            <input type="text" class="form-control" id="field-driver" value="<?= esc($method->driverCode(), 'attr'); ?>" disabled aria-describedby="field-driver-hint">
                                            <input type="hidden" name="driver" value="<?= esc($method->driverCode(), 'attr'); ?>">
                                            <small class="form-hint" id="field-driver-hint"><?= lang('Payments.admin.driverNotAllowed'); ?></small>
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
                                    <div class="mb-3">
                                        <label class="form-label" for="field-position"><?= lang('Payments.admin.fields.position'); ?></label>
                                        <input type="number" min="0" class="form-control<?= isset($errors['position']) ? ' is-invalid' : ''; ?>" id="field-position" name="position"<?= field_aria('field-position', false, isset($errors['position'])); ?> value="<?= esc((string) ($form['position'] ?? '0'), 'attr'); ?>" placeholder="<?= esc(lang('Payments.admin.placeholders.position'), 'attr'); ?>">
                                        <?php if (isset($errors['position'])): ?>
                                            <div class="invalid-feedback d-block" id="field-position-error"><?= esc($errors['position']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= lang('Payments.admin.save'); ?></button>
                <a href="<?= url_to('admin-payment-methods'); ?>" class="btn btn-link"><?= lang('Payments.admin.cancel'); ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection(); ?>
<?php $this->setVar('showsErrors', $errors !== []); // shown above, so the layout adds no error toast ?>
