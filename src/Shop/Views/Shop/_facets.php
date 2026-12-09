<?php
/**
 * Facet filters of a listing: one dropdown per facet group with its
 * values as checkboxes, an "in stock" toggle and a price range, then the
 * active filters as chips (a chip is a label of its checkbox: clicking it
 * removes the filter). A plain GET form: without JavaScript the price
 * button submits it; with htmx every change reloads only the listing
 * (`#<target>`) and pushes the URL. Dropdowns close on an outside click
 * (details[data-dropdown], shop-ui.js).
 *
 * @var string                                  $action   URL of the listing
 * @var array<string, string>                   $hidden   further query parameters to keep (q, sort)
 * @var string                                  $target   id of the element the listing swaps
 * @var IgniterShop\Shop\ViewModels\Facets           $facets
 * @var IgniterShop\Shop\ViewModels\ProductFilters   $filters
 * @var string                                  $clearUrl
 */

use IgniterShop\Catalog\Libraries\Money;

$pill    = 'inline-flex cursor-pointer list-none items-center gap-1.5 rounded-full border-2 px-3.5 py-1 text-xs caps whitespace-nowrap transition-colors';
$idle    = 'border-line hover:border-control';
$active  = 'border-accent bg-accent text-on-accent';
$panel   = 'absolute top-full left-0 z-30 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-card border-2 border-line bg-surface p-2 shadow-[4px_4px_0_var(--color-offset)]';
$field   = 'w-full rounded-control border-2 border-line bg-canvas px-2 py-1.5 focus:border-control focus:outline-none';
$chevron = '<svg class="size-3.5 transition-transform group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6l6 -6"/></svg>';
$chips   = [];
?>
<form method="get" action="<?= esc($action); ?>" class="space-y-3"
      hx-get="<?= esc($action); ?>" hx-trigger="change, submit" hx-target="#<?= esc($target); ?>" hx-swap="outerHTML" hx-push-url="true">
    <h2 class="sr-only"><?= esc(lang('Shop.search.filters')); ?></h2>
    <?php foreach ($hidden as $name => $value): ?>
        <input type="hidden" name="<?= esc($name); ?>" value="<?= esc($value); ?>">
    <?php endforeach; ?>

    <div class="flex flex-wrap items-center gap-2">
        <?php foreach ($facets->groups as $groupIndex => $group): ?>
            <?php
            $selected = array_values(array_filter($group->options, static fn ($option): bool => $option->selected));
            $listId   = $target . '-facet-' . $groupIndex;
            ?>
            <details class="group relative" data-dropdown data-dropdown-key="<?= esc($listId, 'attr'); ?>">
                <summary class="<?= $pill . ' ' . ($selected === [] ? $idle : $active); ?>">
                    <?= esc($group->label); ?>
                    <?php if ($selected !== []): ?><span data-facet-selected>(<?= count($selected); ?>)</span><?php endif; ?>
                    <?= $chevron; ?>
                </summary>
                <fieldset class="<?= $panel; ?>">
                    <legend class="sr-only"><?= esc($group->label); ?></legend>
                    <ul class="max-h-72 space-y-0.5 overflow-y-auto">
                        <?php foreach ($group->options as $option): ?>
                            <?php $id = $listId . '-' . $option->id; ?>
                            <?php if ($option->selected): ?>
                                <?php $chips[] = ['for' => $id, 'label' => $option->label]; ?>
                            <?php endif; ?>
                            <li>
                                <label for="<?= esc($id, 'attr'); ?>" class="flex cursor-pointer items-center gap-2.5 rounded-control px-2 py-1.5 text-sm hover:bg-surface-muted">
                                    <input type="checkbox" id="<?= esc($id, 'attr'); ?>" class="size-4 accent-accent" name="<?= esc($group->param); ?>[]" value="<?= $option->id; ?>" <?= $option->selected ? 'checked' : ''; ?>>
                                    <span class="flex-1"><?= esc($option->label); ?></span>
                                    <?php if ($option->count !== null): ?>
                                        <span class="text-xs text-ink-muted" data-facet-count><?= esc(lang('Shop.search.facetCount', [$option->count])); ?></span>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </fieldset>
            </details>
        <?php endforeach; ?>

        <?php $priceSet = $filters->priceMin !== null || $filters->priceMax !== null; ?>
        <details class="group relative" data-dropdown data-dropdown-key="<?= esc($target, 'attr'); ?>-price">
            <summary class="<?= $pill . ' ' . ($priceSet ? $active : $idle); ?>"><?= esc(lang('Shop.search.price')); ?> (<?= esc(currency_symbol()); ?>) <?= $chevron; ?></summary>
            <div class="<?= $panel; ?> p-3">
                <div class="flex items-end gap-2 text-sm">
                    <label class="flex-1">
                        <span class="block text-xs text-ink-muted"><?= esc(lang('Shop.search.priceMin')); ?></span>
                        <input type="text" inputmode="decimal" id="<?= esc($target); ?>-price-min" name="price_min" size="6" class="<?= $field; ?>"
                               value="<?= $filters->priceMin === null ? '' : esc(Money::toEuros($filters->priceMin)); ?>"
                               placeholder="<?= $facets->priceMin === null ? '' : esc(Money::toEuros($facets->priceMin)); ?>">
                    </label>
                    <span aria-hidden="true" class="pb-2 text-ink-muted">–</span>
                    <label class="flex-1">
                        <span class="block text-xs text-ink-muted"><?= esc(lang('Shop.search.priceMax')); ?></span>
                        <input type="text" inputmode="decimal" id="<?= esc($target); ?>-price-max" name="price_max" size="6" class="<?= $field; ?>"
                               value="<?= $filters->priceMax === null ? '' : esc(Money::toEuros($filters->priceMax)); ?>"
                               placeholder="<?= $facets->priceMax === null ? '' : esc(Money::toEuros($facets->priceMax)); ?>">
                    </label>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm mt-3 w-full"><?= esc(lang('Shop.search.apply')); ?></button>
            </div>
        </details>

        <label class="<?= $pill; ?> <?= $idle; ?> has-[:checked]:border-accent has-[:checked]:bg-accent has-[:checked]:text-on-accent has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-focus">
            <input type="checkbox" class="sr-only" id="<?= esc($target); ?>-in-stock" name="in_stock" value="1" <?= $filters->inStock ? 'checked' : ''; ?>>
            <?= esc(lang('Shop.search.inStock')); ?>
        </label>
    </div>

    <?php if ($chips !== [] || $priceSet): ?>
        <div class="flex flex-wrap items-center gap-2 text-sm" data-active-filters>
            <span class="text-xs text-ink-muted"><?= esc(lang('Shop.search.active')); ?></span>
            <?php foreach ($chips as $chip): ?>
                <label for="<?= esc($chip['for'], 'attr'); ?>" class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-sticker px-3 py-0.5 text-xs hover:bg-offset" title="<?= esc(lang('Shop.search.removeFilter', [$chip['label']]), 'attr'); ?>">
                    <?= esc($chip['label']); ?> <span aria-hidden="true">×</span>
                </label>
            <?php endforeach; ?>
            <?php if ($priceSet): ?>
                <span class="inline-flex items-center rounded-full bg-sticker px-3 py-0.5 text-xs">
                    <?= esc(lang('Shop.search.priceRange', [$filters->priceMin === null ? '…' : format_money($filters->priceMin), $filters->priceMax === null ? '…' : format_money($filters->priceMax)])); ?>
                </span>
            <?php endif; ?>
            <a href="<?= esc($clearUrl); ?>" class="link-caps ml-1 text-xs"><?= esc(lang('Shop.search.clear')); ?></a>
        </div>
    <?php elseif (! $filters->isEmpty()): ?>
        <a href="<?= esc($clearUrl); ?>" class="link-caps text-xs"><?= esc(lang('Shop.search.clear')); ?></a>
    <?php endif; ?>
</form>
