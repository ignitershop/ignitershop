<?php

/**
 * The connection card of Settings › E-mail: the fields of the chosen
 * provider. htmx swaps it when the provider changes.
 *
 * @var array<string, bool|int|string>                                  $values
 * @var array<string, string>                                           $errors
 * @var IgniterShop\Mail\Contracts\MailProviderInterface                    $provider
 * @var list<string>                                                    $fields
 * @var list<string>                                                    $required
 */
$hint = static function (string $field): ?string {
    $text = lang('Mail.hints.' . $field);

    return $text === 'Mail.hints.' . $field ? null : $text;
};
$placeholder = static function (string $field): string {
    $text = lang('Mail.placeholders.' . $field);

    return $text === 'Mail.placeholders.' . $field ? '' : ' placeholder="' . esc($text, 'attr') . '"';
};
?>
<div id="mail-connection">
    <?php if ($provider->description() !== ''): ?>
        <p class="text-secondary"><?= esc($provider->description()); ?></p>
    <?php endif; ?>
    <?php foreach ($fields as $field): ?>
        <?php
        $id    = 'mail-' . $field;
        $value = (string) ($values[$field] ?? '');
        $error = $errors[$field] ?? null;
        $class = 'form-control' . ($error === null ? '' : ' is-invalid');
        $aria  = field_aria($id, $hint($field) !== null, $error !== null);
        ?>
        <div class="mb-3">
            <label class="form-label<?= in_array($field, $required, true) ? ' required' : ''; ?>" for="<?= esc($id, 'attr'); ?>"><?= lang('Mail.fields.' . $field); ?></label>
            <?php if ($field === 'encryption'): ?>
                <select class="form-select<?= $error === null ? '' : ' is-invalid'; ?>" id="<?= esc($id, 'attr'); ?>" name="encryption"<?= $aria; ?>>
                    <?php foreach (['tls', 'ssl', 'none'] as $option): ?>
                        <option value="<?= $option; ?>"<?= $value === $option ? ' selected' : ''; ?>><?= lang('Mail.encryption.' . $option); ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($field === 'password'): ?>
                <input type="password" class="<?= $class; ?>" id="<?= esc($id, 'attr'); ?>" name="password"<?= $aria; ?> value="" autocomplete="new-password"
                       placeholder="<?= ($values['hasPassword'] ?? false) === true ? esc(lang('Mail.passwordStored'), 'attr') : ''; ?>">
                <?php if (($values['hasPassword'] ?? false) === true): ?>
                    <label class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="forgetPassword" value="1">
                        <span class="form-check-label"><?= lang('Mail.forgetPassword'); ?></span>
                    </label>
                <?php endif; ?>
            <?php else: ?>
                <input type="<?= $field === 'port' ? 'number' : 'text'; ?>" class="<?= $class; ?>" id="<?= esc($id, 'attr'); ?>" name="<?= esc($field, 'attr'); ?>"<?= $aria; ?> value="<?= esc($value, 'attr'); ?>"
                       <?= $field === 'port' ? 'min="1" max="65535"' : 'autocomplete="off" spellcheck="false"'; ?><?= $placeholder($field); ?>>
            <?php endif; ?>
            <?php if ($hint($field) !== null): ?>
                <small class="form-hint" id="<?= esc($id . '-hint', 'attr'); ?>"><?= esc($hint($field)); ?></small>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="invalid-feedback d-block" id="<?= esc($id . '-error', 'attr'); ?>"><?= esc($error); ?></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($fields === []): ?>
        <p class="text-secondary mb-0"><?= lang('Mail.noFields'); ?></p>
    <?php endif; ?>
</div>
