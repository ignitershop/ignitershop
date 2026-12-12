<?php $bundle = new \IgniterShop\Core\Bundles\ShopBundle(); ?>
<?php
// View cells the domains add to the head and the end of the body
// (IgniterShop\Core\Config\ShopLayout), by their order.
$layoutCells = static fn (string $slot): array => \IgniterShop\Core\Libraries\OrderedList::names(config(\IgniterShop\Core\Config\ShopLayout::class)->{$slot}, 'cell');

$main = $this->renderSection('main');

// Flash messages from redirects (Shield's "not allowed", dev login, …).
// A page that shows alerts of its own (the sign-in forms render the same
// flash messages) is left to do so, so nothing appears twice.
$showFlash    = ! str_contains($main, 'role="alert"') && ! str_contains($main, 'role="status"');
$flashMessage = $showFlash ? session('message') : null;
$flashError   = $showFlash ? session('error') : null;
$flashErrors  = $showFlash ? session('errors') : null;
$flashErrors  = is_array($flashErrors) ? array_values($flashErrors) : (is_string($flashErrors) ? [$flashErrors] : []);
$hasFlash     = (is_string($flashMessage) && $flashMessage !== '') || (is_string($flashError) && $flashError !== '') || $flashErrors !== [];
?>
<!doctype html>
<html lang="<?= esc(service('request')->getLocale()); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= (new \IgniterShop\Core\Libraries\Favicon())->tags(); ?>
    <?php // The CSP blocks the <style> htmx injects and eval ?>
    <meta name="htmx-config" content='{"includeIndicatorStyles":false,"allowEval":false,"allowScriptTags":false,"historyCacheSize":0,"refreshOnHistoryMiss":true,"attributesToSettle":["class","width","height"]}'>
    <title><?= esc($this->renderSection('title')); ?></title>
    <?= $this->renderSection('head'); ?>
    <?php foreach ($layoutCells('headCells') as $cell): ?>
        <?= view_cell($cell); ?>
    <?php endforeach; ?>
    <?= $bundle->head(); ?>
</head>
<body class="flex min-h-screen flex-col bg-canvas font-sans text-ink antialiased" hx-boost="true">
    <a href="#content" class="skip-link"><?= esc(lang('Shop.nav.skip')); ?></a>
    <?= view_cell('IgniterShop\Shop\Cells\Header::render', ['categoryId' => $menuCategoryId ?? null]); ?>
    <div id="content" class="flex-1 focus:outline-none" tabindex="-1">
        <?php if ($hasFlash): ?>
            <div class="container-shop mt-6 space-y-3">
                <?php if (is_string($flashMessage) && $flashMessage !== ''): ?>
                    <div role="alert" class="alert alert-success"><?= esc($flashMessage); ?></div>
                <?php endif; ?>
                <?php if (is_string($flashError) && $flashError !== ''): ?>
                    <div role="alert" class="alert alert-danger"><?= esc($flashError); ?></div>
                <?php endif; ?>
                <?php if ($flashErrors !== []): ?>
                    <div role="alert" class="alert alert-danger">
                        <ul class="list-disc pl-5">
                            <?php foreach ($flashErrors as $flashErrorItem): ?>
                                <li><?= esc((string) $flashErrorItem); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?= $main; ?>
    </div>
    <?= view_cell('IgniterShop\Pages\Cells\Footer::render'); ?>
    <?php foreach ($layoutCells('bodyCells') as $cell): ?>
        <?= view_cell($cell); ?>
    <?php endforeach; ?>
    <?= $bundle->body(); ?>
<?= $this->include('IgniterShop\Core\Views\Layouts\_lightbox'); ?>
</body>
</html>
