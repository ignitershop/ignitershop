<?php

/**
 * The offer form: a coupon for one product and whether to e-mail it.
 * Inside the ranking (htmx: posts in place) or on its own page.
 *
 * @var int                                                $productId
 * @var string                                             $name
 * @var array<string, string>                              $form
 * @var array<string, string>                              $errors
 * @var list<IgniterShop\Discounts\Enums\DiscountType>         $types
 * @var int                                                $lists
 * @var int                                                $reachable
 * @var list<array{id: int, code: string|null, created_at: string|null, emailed: int, recipients: int, sent: int}> $previous
 * @var bool                                               $inline
 */
$action = url_to('admin-wishlist-offer-create', $productId);
$id     = static fn (string $field): string => 'offer-' . $productId . '-' . $field;
$input  = static function (string $field, string $type, array $extra = []) use ($form, $errors, $id): string {
    $attributes = '';

    foreach ($extra as $key => $value) {
        $attributes .= ' ' . $key . '="' . esc((string) $value, 'attr') . '"';
    }

    return '<input type="' . $type . '" class="form-control' . (isset($errors[$field]) ? ' is-invalid' : '') . '" id="' . esc($id($field), 'attr') . '" name="' . $field . '"' . field_aria($id($field), $field === 'code', isset($errors[$field])) . ' value="' . esc($form[$field] ?? '', 'attr') . '"' . $attributes . '>'
        . (isset($errors[$field]) ? '<div class="invalid-feedback" id="' . esc($id($field) . '-error', 'attr') . '">' . esc($errors[$field]) . '</div>' : '');
};
?>
<form method="post" action="<?= $action; ?>" novalidate data-wishlist-offer-form
      <?php if ($inline): ?>hx-post="<?= $action; ?>" hx-target="#wishlist-offer-<?= $productId; ?>" hx-swap="outerHTML"<?php endif; ?>>
    <?= csrf_field(); ?>
    <h3 class="mb-1"><?= esc(lang('Wishlist.offer.title', [$name])); ?></h3>
    <p class="text-secondary"><?= esc(lang('Wishlist.offer.audience', [$lists, $reachable])); ?></p>
    <?php if ($errors !== []): ?>
        <div class="alert alert-danger" role="alert"><?= lang('Wishlist.offer.formHasErrors'); ?></div>
    <?php endif; ?>
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label required" for="<?= $id('type'); ?>"><?= lang('Wishlist.offer.fields.type'); ?></label>
            <select class="form-select" id="<?= $id('type'); ?>" name="type">
                <?php foreach ($types as $type): ?>
                    <option value="<?= esc($type->value, 'attr'); ?>"<?= ($form['type'] ?? '') === $type->value ? ' selected' : ''; ?>><?= esc($type->label()); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('percent'); ?>"><?= lang('Wishlist.offer.fields.percent'); ?></label>
            <div class="input-group has-validation">
                <?= $input('percent', 'text', ['inputmode' => 'decimal', 'placeholder' => lang('Wishlist.offer.placeholders.percent')]); ?>
                <span class="input-group-text">%</span>
            </div>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('amount'); ?>"><?= lang('Wishlist.offer.fields.amount'); ?> (<?= esc(currency_symbol()); ?>)</label>
            <?= $input('amount', 'text', ['inputmode' => 'decimal', 'placeholder' => lang('Wishlist.offer.placeholders.amount')]); ?>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('code'); ?>"><?= lang('Wishlist.offer.fields.code'); ?></label>
            <?= $input('code', 'text', ['maxlength' => 64, 'placeholder' => lang('Wishlist.offer.placeholders.code')]); ?>
            <small class="form-hint" id="<?= $id('code'); ?>-hint"><?= lang('Wishlist.offer.hints.code'); ?></small>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('starts_at'); ?>"><?= lang('Wishlist.offer.fields.starts_at'); ?></label>
            <?= $input('starts_at', 'datetime-local'); ?>
        </div>
        <div class="col-md-3">
            <label class="form-label required" for="<?= $id('ends_at'); ?>"><?= lang('Wishlist.offer.fields.ends_at'); ?></label>
            <?= $input('ends_at', 'datetime-local', ['required' => 'required']); ?>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('usage_limit'); ?>"><?= lang('Wishlist.offer.fields.usage_limit'); ?></label>
            <?= $input('usage_limit', 'number', ['min' => 1, 'placeholder' => lang('Wishlist.offer.placeholders.usage_limit')]); ?>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="<?= $id('usage_limit_per_customer'); ?>"><?= lang('Wishlist.offer.fields.usage_limit_per_customer'); ?></label>
            <?= $input('usage_limit_per_customer', 'number', ['min' => 1, 'placeholder' => lang('Wishlist.offer.placeholders.usage_limit_per_customer')]); ?>
        </div>
        <div class="col-12">
            <label class="form-check">
                <input class="form-check-input" type="checkbox" name="logged_in_only" value="1"<?= ($form['logged_in_only'] ?? '') === '1' ? ' checked' : ''; ?>>
                <span class="form-check-label"><?= lang('Wishlist.offer.fields.logged_in_only'); ?></span>
            </label>
            <label class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="send" value="1"<?= ($form['send'] ?? '') === '1' ? ' checked' : ''; ?><?= $reachable === 0 ? ' disabled' : ''; ?>>
                <span class="form-check-label fw-bold"><?= esc(lang('Wishlist.offer.fields.send', [$reachable])); ?></span>
                <span class="form-check-description"><?= lang('Wishlist.offer.hints.send'); ?></span>
            </label>
        </div>
    </div>
    <?php if ($previous !== []): ?>
        <div class="mt-3">
            <div class="text-secondary small mb-1"><?= lang('Wishlist.offer.previous'); ?></div>
            <ul class="list-unstyled small mb-0">
                <?php foreach ($previous as $offer): ?>
                    <li><code><?= esc((string) $offer['code']); ?></code> · <?= esc((string) $offer['created_at']); ?> · <?= esc(lang('Wishlist.offer.sentCount', [$offer['sent'], $offer['recipients']])); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <div class="mt-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><?= icon('discount'); ?><?= lang('Wishlist.offer.submit'); ?></button>
        <?php if (! $inline): ?>
            <a href="<?= url_to('admin-wishlist'); ?>" class="btn"><?= lang('Wishlist.offer.cancel'); ?></a>
        <?php endif; ?>
    </div>
</form>
