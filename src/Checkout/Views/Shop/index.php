<?php

use IgniterShop\Checkout\Libraries\CheckoutForm;

/**
 * The checkout. Mobile first: one column of numbered sections (contact,
 * address, where to deliver, shipping and payment, consent), the order
 * summary beside them on large screens.
 *
 * Every field checks itself in the browser as the customer leaves it, with
 * the same plain messages the server uses (CheckoutForm::messages()), and
 * the form does not send while something is missing (checkoutForm,
 * public/assets/js/shop-ui.js). The server validates again.
 *
 * "Buying for a company" is a switch that shows the company fields; where to
 * deliver is a choice between the billing address and another one, which
 * shows the second address. Both work without JavaScript (CSS :has()).
 *
 * @var \IgniterShop\Cart\Data\CartTotals                   $totals
 * @var array<string, string>                           $form
 * @var array<string, string>                           $errors
 * @var list<\IgniterShop\Shipping\Data\ShippingQuote>      $shippingOptions
 * @var list<\IgniterShop\Payments\Data\PaymentOption>      $paymentOptions only those allowed with the chosen shipping
 * @var string|null                                     $message         flash message of a redirect to this page (the layout skips its own flash block here)
 * @var string|null                                     $error           flash error of a redirect to this page (for example an expired form)
 * @var string|null                                     $termsUrl
 * @var bool                                            $termsAvailable
 * @var array<string, string>                           $infoLinks       title => URL of the pages linked for information (privacy, withdrawal, complaints)
 * @var bool                                            $saveContact     whether e-mail and consent are kept on the cart as they change (cart reminders)
 * @var string|null                                     $loginUrl        sign-in link offered to a guest, null when signed in
 * @var array<string, string>                           $countries       code => name
 * @var array<string, string>                           $zipPatterns     country => JavaScript pattern, '' = other countries
 * @var array<string, array<string, array{pattern: string|null, example: string, message: string}>> $businessIds country => field => what the browser checks, '' = other countries
 */
$heading = 'flex items-center gap-3 font-sans text-xs font-bold tracking-[0.12em] text-accent-ink uppercase';
$number  = 'inline-flex size-6 items-center justify-center rounded-full bg-accent text-[0.7rem] text-on-accent';

/**
 * One labelled field with its hint and its (server or browser) message.
 *
 * @param array{type?: string, required?: bool, autocomplete?: string, inputmode?: string, pattern?: string, hint?: string, maxlength?: int, wrap?: string, uppercase?: bool, placeholder?: string, invalid?: string} $o
 */
$field = static function (string $name, string $label, array $o = []) use ($form, $errors): string {
    $id       = 'checkout-' . str_replace('_', '-', $name);
    $error    = $errors[$name] ?? '';
    $required = $o['required'] ?? true;
    $messages = CheckoutForm::messages($name);
    $example  = $o['placeholder'] ?? lang('Checkout.placeholders.' . preg_replace('/^(billing|shipping)_/', '', $name));
    $describe = trim(($o['hint'] ?? '') !== '' ? $id . '-hint ' : '') . ' ' . $id . '-error';

    $attrs = ' type="' . esc($o['type'] ?? 'text', 'attr') . '" id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '"'
        . ' value="' . esc($form[$name] ?? '', 'attr') . '" placeholder="' . esc($example, 'attr') . '"'
        . ' maxlength="' . ($o['maxlength'] ?? 191) . '" data-check'
        . ($required ? ' required aria-required="true"' : '')
        . (isset($o['autocomplete']) ? ' autocomplete="' . esc($o['autocomplete'], 'attr') . '"' : '')
        . (isset($o['inputmode']) ? ' inputmode="' . esc($o['inputmode'], 'attr') . '"' : '')
        . (isset($o['pattern']) ? ' pattern="' . esc($o['pattern'], 'attr') . '"' : '')
        . (($o['uppercase'] ?? false) ? ' autocapitalize="characters"' : '')
        . ' data-msg-required="' . esc($messages['required'] ?? '', 'attr') . '"'
        . ' data-msg-invalid="' . esc($o['invalid'] ?? $messages['regex_match'] ?? ($messages['valid_email'] ?? ''), 'attr') . '"'
        . ' aria-describedby="' . esc(trim($describe), 'attr') . '"'
        . ($error !== '' ? ' aria-invalid="true" data-touched' : '');

    return '<div class="' . esc($o['wrap'] ?? '', 'attr') . '">'
        . '<label for="' . esc($id, 'attr') . '" class="field-label">' . esc($label)
        . ($required ? '' : ' <span class="font-normal text-ink-muted">' . esc(lang('Checkout.optional')) . '</span>') . '</label>'
        . '<input class="field-input' . (($o['uppercase'] ?? false) ? ' uppercase' : '') . '"' . $attrs . '>'
        . (($o['hint'] ?? '') !== '' ? '<p id="' . esc($id, 'attr') . '-hint" class="field-hint">' . esc($o['hint']) . '</p>' : '')
        . '<p id="' . esc($id, 'attr') . '-error" class="field-error" aria-live="polite"' . ($error === '' ? ' hidden' : '') . '>' . esc($error) . '</p>'
        . '</div>';
};

/**
 * A country select of the address.
 */
$country = static function (string $name) use ($form, $errors, $countries): string {
    $id     = 'checkout-' . str_replace('_', '-', $name);
    $error  = $errors[$name] ?? '';
    $chosen = $form[$name] ?? '';
    $flags  = base_url('assets/vendor/tabler/flags/');
    $html   = '<div><label for="' . esc($id, 'attr') . '" class="field-label">' . esc(lang('Checkout.fields.country')) . '</label>'
        . '<div class="relative"><img' . ($chosen === '' ? ' hidden' : ' src="' . esc($flags . strtolower($chosen) . '.svg', 'attr') . '"') . ' alt="" class="field-flag" data-flag="' . esc($flags, 'attr') . '">'
        . '<select id="' . esc($id, 'attr') . '" name="' . esc($name, 'attr') . '" class="field-input field-select" required data-check data-country'
        . ' data-msg-required="' . esc(CheckoutForm::messages($name)['required'] ?? '', 'attr') . '" aria-describedby="' . esc($id, 'attr') . '-error"'
        . ' autocomplete="' . (str_starts_with($name, 'shipping') ? 'shipping' : 'billing') . ' country"' . ($error !== '' ? ' aria-invalid="true" data-touched' : '') . '>';

    // No country to start with: the customer has to choose one.
    if ($chosen === '') {
        $html .= '<option value="" selected>' . esc(lang('Checkout.chooseCountry')) . '</option>';
    }

    foreach ($countries as $code => $label) {
        $html .= '<option value="' . esc($code, 'attr') . '"' . ($chosen === (string) $code ? ' selected' : '') . '>' . esc($label) . '</option>';
    }

    return $html . '</select></div><p id="' . esc($id, 'attr') . '-error" class="field-error" aria-live="polite"' . ($error === '' ? ' hidden' : '') . '>' . esc($error) . '</p></div>';
};

$zipPattern = static fn (string $countryField): string => $zipPatterns[$form[$countryField] ?? ''] ?? $zipPatterns[''];

/**
 * Options of a business id field in the billing country: its pattern,
 * placeholder and message. The browser swaps them when the country changes.
 *
 * @return array{pattern?: string, placeholder: string, invalid: string, maxlength: int}
 */
$businessId = static function (string $name) use ($businessIds, $form): array {
    $format = ($businessIds[$form['billing_country_code'] ?? ''] ?? $businessIds[''])[$name];

    return ['placeholder' => $format['example'], 'invalid' => $format['message'], 'maxlength' => 32] + ($format['pattern'] === null ? [] : ['pattern' => $format['pattern']]);
};
$phone      = trim(CheckoutForm::PHONE_PATTERN, '^$');
$sameAddress = ($form['ship_to_billing'] ?? '1') === '1';
$errorCount  = count(array_diff_key($errors, ['coupon_code' => true]));

// While cart reminders are on, a change of the e-mail or the consent box is
// saved on the cart (checkout/contact); the response only refreshes the CSRF token.
$contactSave = ($saveContact ?? false) ? ' hx-post="' . esc(url_to('checkout-contact'), 'attr') . '" hx-trigger="change" hx-swap="none"' : '';
$checked     = static fn (string $name, string $value = '1'): string => ($form[$name] ?? '') === $value ? ' checked' : '';
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= esc(lang('Checkout.title')); ?><?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main class="container-shop py-8 sm:py-10">
    <?= $this->setVar('step', 2)->include('IgniterShop\Cart\Views\Shop\_steps'); ?>

    <h1 class="mt-6 text-4xl sm:mt-8 sm:text-6xl"><?= esc(lang('Checkout.title')); ?></h1>

    <?php if (! $termsAvailable) : ?>
        <div role="alert" class="alert alert-warning mt-6"><?= esc(lang('Checkout.errors.termsUnavailable')); ?></div>
    <?php endif; ?>

    <?php if (($message ?? null) !== null) : ?>
        <p role="status" class="alert alert-success mt-6"><?= esc($message); ?></p>
    <?php endif; ?>

    <?php if (($error ?? null) !== null) : ?>
        <p role="alert" class="alert alert-danger mt-6"><?= esc($error); ?></p>
    <?php endif; ?>

    <div role="alert" class="alert alert-danger mt-6" id="checkout-summary-errors" tabindex="-1"<?= $errorCount === 0 ? ' hidden' : ''; ?>>
        <p class="font-bold" data-error-count-text><?= esc(lang('Checkout.messages.summary', [$errorCount])); ?></p>
        <ul class="mt-2 space-y-1" data-error-list>
            <?php foreach ($errors as $name => $fieldError) : ?>
                <?php if ($name !== 'coupon_code') : ?>
                    <li><a href="#checkout-<?= esc(str_replace('_', '-', (string) $name), 'attr'); ?>" class="underline underline-offset-2"><?= esc($fieldError); ?></a></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>

    <?php // Screen reader announcement of a shipping or payment choice, filled out of band (Cart _status) ?>
    <div id="cart-status" class="sr-only" aria-live="polite" aria-atomic="true"></div>

    <?php // On a phone the summary is below the form; this bar shows the total at the top. ?>
    <details class="group panel mt-6 px-4 py-3 lg:hidden" data-checkout-bar>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-bold">
            <span><span aria-hidden="true" class="mr-1 inline-block transition-transform group-open:rotate-45">+</span> <?= esc(lang('Checkout.showOrder')); ?></span>
            <?= view('IgniterShop\Checkout\Views\Shop\_bar_total', ['totals' => $totals, 'oob' => false], ['saveData' => false]); ?>
        </summary>
        <?= $this->include('IgniterShop\Checkout\Views\Shop\_items'); ?>
        <?= view('IgniterShop\Checkout\Views\Shop\_summary', ['totals' => $totals, 'id' => 'checkout-bar-totals', 'oob' => false], ['saveData' => false]); ?>
    </details>

    <form action="<?= esc(url_to('checkout-place'), 'attr'); ?>" method="post" hx-boost="false" novalidate
          class="checkout-form mt-6 grid items-start gap-10 sm:mt-8 lg:grid-cols-[1fr_24rem]"
          x-data="checkoutForm" x-on:focusout="leave($event)" x-on:input="type($event)" x-on:change="change($event)" x-on:submit="submit($event)"
          data-zip-patterns="<?= esc(json_encode($zipPatterns, JSON_THROW_ON_ERROR), 'attr'); ?>"
          data-business-ids="<?= esc(json_encode($businessIds, JSON_THROW_ON_ERROR), 'attr'); ?>"
          data-summary-one="<?= esc(lang('Checkout.messages.summary', [1]), 'attr'); ?>" data-summary-few="<?= esc(lang('Checkout.messages.summary', [2]), 'attr'); ?>" data-summary-many="<?= esc(lang('Checkout.messages.summary', [5]), 'attr'); ?>" data-summary-other="<?= esc(lang('Checkout.messages.summary', [5]), 'attr'); ?>">
        <?= csrf_field(); ?>
        <div class="space-y-10">
            <fieldset class="grid gap-x-4 gap-y-5 sm:grid-cols-2">
                <legend class="<?= $heading; ?> mb-5"><span class="<?= $number; ?>">1</span><?= esc(lang('Checkout.sections.contact')); ?></legend>
                <?php if ($loginUrl !== null): ?>
                    <p class="text-sm text-ink-muted sm:col-span-2"><?= esc(lang('Checkout.haveAccount')); ?> <a href="<?= esc($loginUrl, 'attr'); ?>" class="link"><?= esc(lang('Checkout.signIn')); ?></a></p>
                <?php endif; ?>
                <div<?= $contactSave; ?>><?= $field('email', lang('Checkout.fields.email'), ['type' => 'email', 'autocomplete' => 'email', 'inputmode' => 'email', 'maxlength' => 254, 'hint' => lang('Checkout.hints.email')]); ?></div>
                <?= $field('phone', lang('Checkout.fields.phone'), ['type' => 'tel', 'autocomplete' => 'tel', 'inputmode' => 'tel', 'pattern' => $phone, 'maxlength' => 32, 'hint' => lang('Checkout.hints.phone')]); ?>
                <?= $field('first_name', lang('Checkout.fields.first_name'), ['autocomplete' => 'given-name', 'maxlength' => 100]); ?>
                <?= $field('last_name', lang('Checkout.fields.last_name'), ['autocomplete' => 'family-name', 'maxlength' => 100]); ?>
            </fieldset>

            <fieldset class="grid gap-x-4 gap-y-5 sm:grid-cols-2">
                <legend class="<?= $heading; ?> mb-5"><span class="<?= $number; ?>">2</span><?= esc(lang('Checkout.sections.billing')); ?></legend>
                <?= $field('billing_street', lang('Checkout.fields.street'), ['autocomplete' => 'billing street-address', 'wrap' => 'sm:col-span-2']); ?>
                <div class="grid grid-cols-[2fr_1fr] gap-x-4 gap-y-5 sm:col-span-2 sm:grid-cols-[1fr_10rem]">
                    <?= $field('billing_city', lang('Checkout.fields.city'), ['autocomplete' => 'billing address-level2']); ?>
                    <?= $field('billing_zip', lang('Checkout.fields.zip'), ['autocomplete' => 'billing postal-code', 'inputmode' => 'numeric', 'pattern' => $zipPattern('billing_country_code'), 'maxlength' => 10]); ?>
                </div>
                <?= $country('billing_country_code'); ?>

                <div class="sm:col-span-2">
                    <label class="switch-row">
                        <input type="checkbox" name="is_company" value="1" class="switch" id="checkout-is-company"<?= $checked('is_company'); ?>>
                        <span>
                            <span class="block font-bold"><?= esc(lang('Checkout.fields.is_company')); ?></span>
                            <span class="block text-sm text-ink-muted"><?= esc(lang('Checkout.hints.company')); ?></span>
                        </span>
                    </label>
                </div>
                <div class="checkout-company grid gap-x-4 gap-y-5 rounded-card border-2 border-dashed border-line p-4 sm:col-span-2 sm:grid-cols-3">
                    <?= $field('company_name', lang('Checkout.fields.company_name'), ['autocomplete' => 'organization', 'maxlength' => 255, 'wrap' => 'sm:col-span-3']); ?>
                    <?= $field('company_id', lang('Checkout.fields.company_id'), $businessId('company_id')); ?>
                    <?= $field('tax_id', lang('Checkout.fields.tax_id'), ['required' => false, ...$businessId('tax_id')]); ?>
                    <?= $field('vat_id', lang('Checkout.fields.vat_id'), ['required' => false, 'uppercase' => true, 'hint' => lang('Checkout.hints.vat_id'), ...$businessId('vat_id')]); ?>
                </div>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="<?= $heading; ?> mb-5"><span class="<?= $number; ?>">3</span><?= esc(lang('Checkout.sections.shipping')); ?></legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="choice-card">
                        <input type="radio" name="ship_to_billing" value="1"<?= $sameAddress ? ' checked' : ''; ?>>
                        <span class="block font-bold"><?= esc(lang('Checkout.shipTo.same')); ?></span>
                        <span class="block text-sm text-ink-muted"><?= esc(lang('Checkout.shipTo.sameHint')); ?></span>
                    </label>
                    <label class="choice-card">
                        <input type="radio" name="ship_to_billing" value="" id="checkout-ship-elsewhere"<?= $sameAddress ? '' : ' checked'; ?>>
                        <span class="block font-bold"><?= esc(lang('Checkout.shipTo.other')); ?></span>
                        <span class="block text-sm text-ink-muted"><?= esc(lang('Checkout.shipTo.otherHint')); ?></span>
                    </label>
                </div>
                <div class="checkout-shipping grid gap-x-4 gap-y-5 rounded-card border-2 border-dashed border-line p-4 sm:grid-cols-2">
                    <?= $field('shipping_name', lang('Checkout.fields.name'), ['autocomplete' => 'shipping name']); ?>
                    <?= $field('shipping_company', lang('Checkout.fields.company_name'), ['required' => false, 'autocomplete' => 'shipping organization']); ?>
                    <?= $field('shipping_street', lang('Checkout.fields.street'), ['autocomplete' => 'shipping street-address', 'wrap' => 'sm:col-span-2']); ?>
                    <div class="grid grid-cols-[2fr_1fr] gap-x-4 gap-y-5 sm:col-span-2 sm:grid-cols-[1fr_10rem]">
                        <?= $field('shipping_city', lang('Checkout.fields.city'), ['autocomplete' => 'shipping address-level2']); ?>
                        <?= $field('shipping_zip', lang('Checkout.fields.zip'), ['autocomplete' => 'shipping postal-code', 'inputmode' => 'numeric', 'pattern' => $zipPattern('shipping_country_code'), 'maxlength' => 10]); ?>
                    </div>
                    <?= $country('shipping_country_code'); ?>
                    <?= $field('shipping_phone', lang('Checkout.fields.phone'), ['type' => 'tel', 'required' => false, 'autocomplete' => 'shipping tel', 'inputmode' => 'tel', 'pattern' => $phone, 'maxlength' => 32, 'hint' => lang('Checkout.hints.shipping_phone')]); ?>
                </div>
            </fieldset>

            <div>
                <p class="<?= $heading; ?> mb-5"><span class="<?= $number; ?>">4</span><?= esc(lang('Checkout.sections.methods')); ?></p>
                <?= $this->include('IgniterShop\Checkout\Views\Shop\_methods'); ?>
            </div>

            <details class="group rounded-card border-2 border-line bg-surface px-4 py-3"<?= ($form['note'] ?? '') !== '' ? ' open' : ''; ?>>
                <summary class="cursor-pointer list-none font-bold"><span aria-hidden="true" class="mr-1 inline-block transition-transform group-open:rotate-45">+</span> <?= esc(lang('Checkout.addNote')); ?></summary>
                <label for="checkout-note" class="sr-only"><?= esc(lang('Checkout.fields.note')); ?></label>
                <textarea id="checkout-note" name="note" rows="3" maxlength="1000" placeholder="<?= esc(lang('Checkout.placeholders.note'), 'attr'); ?>" class="field-input mt-3"><?= esc($form['note'] ?? ''); ?></textarea>
            </details>

            <div class="space-y-4">
                <div>
                    <label class="check-row">
                        <input type="checkbox" name="terms" value="1" class="check" id="checkout-terms" required data-check
                               data-msg-required="<?= esc(lang('Checkout.messages.terms'), 'attr'); ?>" aria-describedby="checkout-terms-error"<?= isset($errors['terms']) ? ' aria-invalid="true" data-touched' : ''; ?><?= $checked('terms'); ?>>
                        <span>
                            <?php if ($termsUrl !== null) : ?>
                                <?= lang('Checkout.termsLink', ['<a href="' . esc($termsUrl, 'attr') . '" class="underline underline-offset-2" target="_blank" rel="noopener">' . esc(lang('Checkout.termsName')) . '</a>']); ?>
                            <?php else : ?>
                                <?= esc(lang('Checkout.termsLink', [lang('Checkout.termsName')])); ?>
                            <?php endif; ?>
                        </span>
                    </label>
                    <p id="checkout-terms-error" class="field-error ml-9" aria-live="polite"<?= isset($errors['terms']) ? '' : ' hidden'; ?>><?= esc($errors['terms'] ?? ''); ?></p>
                    <?php if ($infoLinks !== []) : ?>
                        <?php
                        $infoAnchors = [];

                        foreach ($infoLinks as $infoTitle => $infoUrl) {
                            $infoAnchors[] = '<a href="' . esc($infoUrl, 'attr') . '" class="underline underline-offset-2" target="_blank" rel="noopener">' . esc((string) $infoTitle) . '</a>';
                        }
                        ?>
                        <p class="mt-2 ml-9 text-sm text-ink-muted" data-checkout-info-links><?= lang('Checkout.infoLinks', [implode(esc(lang('Checkout.infoSeparator')), $infoAnchors)]); ?></p>
                    <?php endif; ?>
                </div>
                <label class="check-row"<?= $contactSave; ?>>
                    <input type="checkbox" name="marketing_consent" value="1" class="check"<?= $checked('marketing_consent'); ?>>
                    <span class="text-sm text-ink-muted"><?= esc(lang('Checkout.fields.marketing_consent')); ?></span>
                </label>
            </div>
        </div>

        <aside class="lg:sticky lg:top-36 lg:border-l-2 lg:border-line lg:pl-8">
            <h2 class="font-sans text-xs font-bold tracking-[0.12em] text-accent-ink uppercase"><?= esc(lang('Checkout.sections.summary')); ?></h2>
            <?= $this->include('IgniterShop\Checkout\Views\Shop\_items'); ?>
            <?= view('IgniterShop\Checkout\Views\Shop\_coupon', ['totals' => $totals, 'couponError' => $errors['coupon_code'] ?? null, 'couponMessage' => null]); ?>
            <?= view('IgniterShop\Checkout\Views\Shop\_summary', ['totals' => $totals, 'id' => 'checkout-totals', 'oob' => false], ['saveData' => false]); ?>
            <p class="mt-2 text-xs text-ink-muted"><?= esc(lang($totals->vatPayer ? 'Checkout.totalHint' : 'Checkout.totalHintNoVat')); ?></p>
            <button type="submit" class="btn btn-primary mt-6 w-full py-4 text-lg"<?= $termsAvailable ? '' : ' disabled'; ?>><?= esc(lang('Checkout.submit')); ?></button>
            <p class="mt-4 text-center text-sm"><a href="<?= esc(url_to('cart'), 'attr'); ?>" class="link-caps text-xs"><?= esc(lang('Checkout.backToCart')); ?></a></p>
        </aside>
    </form>

    <?php // The coupon fields above belong to these forms (form="…"); forms cannot be nested. ?>
    <form id="checkout-coupon-form" action="<?= esc(url_to('checkout-coupon'), 'attr'); ?>" method="post"
          hx-post="<?= esc(url_to('checkout-coupon'), 'attr'); ?>" hx-target="#checkout-coupon" hx-swap="outerHTML"><?= csrf_field(); ?></form>
    <form id="checkout-coupon-remove-form" action="<?= esc(url_to('checkout-coupon-remove'), 'attr'); ?>" method="post"
          hx-post="<?= esc(url_to('checkout-coupon-remove'), 'attr'); ?>" hx-target="#checkout-coupon" hx-swap="outerHTML"><?= csrf_field(); ?></form>
</main>
<?= $this->endSection(); ?>
