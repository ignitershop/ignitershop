<?php

/**
 * Paging of an admin list: previous, "page X of N", next. Nothing when the
 * list fits on one page. The links are plain URLs (they work without
 * JavaScript and are boosted); with $target they load only the list
 * fragment into that element with htmx and push the URL.
 *
 *     view('IgniterShop\Core\Views\Layouts\Admin\_pagination', [
 *         'page' => $page, 'pageCount' => $pageCount, 'pageUrl' => $pageUrl, 'target' => '#orders-table',
 *     ], ['saveData' => false])
 *
 * @var int                       $page
 * @var int                       $pageCount
 * @var callable(int): string     $pageUrl   the URL of a page, keeping the list's filters
 * @var string|null               $target    CSS selector of the list fragment, or null
 */
$target ??= null;
$link   = static function (int $number, string $label, string $icon, bool $disabled) use ($pageUrl, $target): string {
    $content = $icon === 'chevron-left'
        ? icon($icon) . '<span>' . esc($label) . '</span>'
        : '<span>' . esc($label) . '</span>' . icon($icon);

    if ($disabled) {
        return '<li class="page-item disabled"><span class="page-link" aria-disabled="true">' . $content . '</span></li>';
    }

    $url = esc($pageUrl($number), 'attr');
    $htmx = $target === null ? '' : ' hx-get="' . $url . '" hx-target="' . esc($target, 'attr') . '" hx-push-url="true"';

    return '<li class="page-item"><a class="page-link" href="' . $url . '"' . $htmx . '>' . $content . '</a></li>';
};
?>
<?php if ($pageCount > 1): ?>
    <nav class="ms-auto" aria-label="<?= esc(lang('App.admin.pagination.label'), 'attr'); ?>" data-pagination>
        <ul class="pagination m-0">
            <?= $link($page - 1, lang('App.admin.pagination.previous'), 'chevron-left', $page <= 1); ?>
            <li class="page-item active" aria-current="page"><span class="page-link"><?= esc(lang('App.admin.pagination.page', [$page, $pageCount])); ?></span></li>
            <?= $link($page + 1, lang('App.admin.pagination.next'), 'chevron-right', $page >= $pageCount); ?>
        </ul>
    </nav>
<?php endif; ?>
