<?php

/**
 * One labelled form control.
 *
 * @var string                     $name     form field, nested with dots ("variant.sku")
 * @var string                     $label
 * @var string                     $value
 * @var array<string, string>      $errors
 * @var string|null                $type     text (default), number, select, checkbox
 * @var array<int|string, string>  $choices  for a select
 * @var bool|null                  $required
 * @var string|null                $hint
 * @var string|null                $suffix   e.g. €
 * @var string|null                $empty    label of the empty choice of a select
 * @var string|null                $placeholder example value, over Catalog.placeholders.<last part of the name>
 */
$type ??= 'text';
$required ??= false;
$hint ??= null;
$suffix ??= null;
$empty ??= null;
$choices ??= [];

$parts      = explode('.', $name);
$inputName  = array_shift($parts) . implode('', array_map(static fn (string $part): string => '[' . $part . ']', $parts));
$id         = 'field-' . str_replace('.', '-', $name);
$error      = $errors[$name] ?? null;
$invalid    = $error === null ? '' : ' is-invalid';
$exampleKey = 'Catalog.placeholders.' . substr((string) strrchr('.' . $name, '.'), 1); // "variant.price" => price
$placeholder ??= lang($exampleKey) === $exampleKey ? null : lang($exampleKey);
$example    = $placeholder === null || $placeholder === '' ? '' : ' placeholder="' . esc($placeholder, 'attr') . '"';
$aria       = field_aria($id, $hint !== null, $error !== null);
?>
<div class="mb-3">
    <?php if ($type === 'checkbox'): ?>
        <input type="hidden" name="<?= esc($inputName, 'attr'); ?>" value="0">
        <label class="form-check">
            <input type="checkbox" class="form-check-input<?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>" value="1"<?= $value === '1' ? ' checked' : ''; ?><?= $aria; ?>>
            <span class="form-check-label"><?= esc($label); ?></span>
        </label>
    <?php else: ?>
        <label class="form-label<?= $required ? ' required' : ''; ?>" for="<?= esc($id, 'attr'); ?>"><?= esc($label); ?></label>
        <?php if ($type === 'select'): ?>
            <select class="form-select<?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>"<?= $aria; ?>>
                <?php if ($empty !== null): ?>
                    <option value=""><?= esc($empty); ?></option>
                <?php endif; ?>
                <?php foreach ($choices as $choiceValue => $choiceLabel): ?>
                    <option value="<?= esc((string) $choiceValue, 'attr'); ?>"<?= (string) $choiceValue === $value ? ' selected' : ''; ?>><?= esc($choiceLabel); ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif ($suffix !== null): ?>
            <div class="input-group">
                <input type="text" inputmode="decimal" class="form-control<?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>"<?= $aria; ?> value="<?= esc($value, 'attr'); ?>"<?= $example; ?>>
                <span class="input-group-text"><?= esc($suffix); ?></span>
            </div>
        <?php else: ?>
            <input type="<?= esc($type, 'attr'); ?>" class="form-control<?= $invalid; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($inputName, 'attr'); ?>"<?= $aria; ?> value="<?= esc($value, 'attr'); ?>"<?= $example; ?>>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($hint !== null): ?>
        <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= esc($hint); ?></small>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
    <?php endif; ?>
</div>
