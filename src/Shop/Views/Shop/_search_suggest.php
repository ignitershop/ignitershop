<?php
/**
 * Live results under the header search field (htmx fragment). Empty when
 * the query is too short, so the box disappears.
 *
 * @var string                                  $allUrl
 * @var list<IgniterShop\Shop\ViewModels\SearchHit> $hits
 * @var string                                  $query
 * @var bool                                    $searched whether the query was long enough to search
 */
?>
<?php if ($hits !== []): ?>
    <div class="mt-1 rounded border border-stone-200 bg-white p-2 shadow-lg">
        <p class="sr-only"><?= esc(lang('Shop.search.suggestions')); ?></p>
        <ul class="divide-y divide-stone-100">
            <?php foreach ($hits as $hit): ?>
                <li>
                    <a href="<?= esc(url_to('shop-product', $hit->card->slug)); ?>" class="flex items-center gap-3 px-2 py-2 hover:bg-stone-50">
                        <?php if ($hit->card->image !== null): ?>
                            <img src="<?= esc($hit->card->image->thumbnail); ?>" alt="" width="40" height="40" class="h-10 w-10 rounded object-cover">
                        <?php endif; ?>
                        <span class="flex-1"><?= $hit->nameHtml; // Highlight::toHtml(): escaped?></span>
                        <span class="text-sm text-stone-600"><?= esc(format_money($hit->card->price->priceGross)); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <a href="<?= esc($allUrl); ?>" class="mt-1 block px-2 py-1 text-sm underline"><?= esc(lang('Shop.search.showAll')); ?></a>
    </div>
<?php elseif ($searched): ?>
    <div class="mt-1 rounded border border-stone-200 bg-white p-3 text-sm text-stone-600 shadow-lg"><?= esc(lang('Shop.search.empty', [$query])); ?></div>
<?php endif; ?>
