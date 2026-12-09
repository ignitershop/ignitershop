<?php
/**
 * One labelled form field. Errors come from the flashed `errors`.
 *
 * @var string      $name
 * @var string      $label
 * @var string      $value
 * @var string|null $type
 * @var bool|null   $required
 * @var string|null $autocomplete
 * @var string|null $example      placeholder; null takes Account.placeholders.<name>
 */
$type         ??= 'text';
$required     ??= false;
$autocomplete ??= '';
$id           = 'account-' . str_replace('_', '-', $name);
$errors       = session('errors');
$error        = is_array($errors) && isset($errors[$name]) ? (string) $errors[$name] : null;
$example      ??= lang('Account.placeholders.' . $name);
$placeholder  = $example === '' || $example === 'Account.placeholders.' . $name ? '' : ' placeholder="' . esc($example, 'attr') . '"';
?>
<div>
    <label for="<?= esc($id, 'attr'); ?>" class="block text-sm font-medium"><?= esc($label); ?><?= $required ? ' *' : ''; ?></label>
    <input type="<?= esc($type, 'attr'); ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($name, 'attr'); ?>"
        value="<?= esc($value, 'attr'); ?>"<?= $placeholder; ?><?= $autocomplete !== '' ? ' autocomplete="' . esc($autocomplete, 'attr') . '"' : ''; ?><?= $required ? ' required' : ''; ?><?= $error !== null ? ' aria-invalid="true"' : ''; ?>
        class="mt-1 w-full rounded-md border px-3 py-2 <?= $error !== null ? 'border-red-600' : 'border-stone-300'; ?>">
</div>
