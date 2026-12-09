<?php

/**
 * The command palette in the top bar: the trigger and its dialog. Ctrl+K /
 * Cmd+K, or / outside a field, opens it anywhere in the admin
 * (public/assets/js/command-palette.js).
 *
 * With nothing typed it lists the quick actions (the sidebar entries the
 * user may open, then AdminSearch::$actions), filtered in the browser as
 * the user types. From two characters on, htmx asks admin/search for the
 * records and puts them above. Without JavaScript the trigger is a link to
 * the full results page.
 *
 * @var list<array{label: string, url: string, icon: string, section: string}> $adminPalette
 */
?>
<div class="command-palette" x-data="commandPalette" x-on:keydown.window="onGlobalKey($event)">
    <a href="<?= url_to('admin-search'); ?>" hx-boost="false" class="btn command-palette-trigger" x-ref="trigger" x-on:click.prevent="open()"
       aria-haspopup="dialog" aria-keyshortcuts="Control+K Meta+K /" aria-label="<?= esc(lang('Admin.search.trigger'), 'attr'); ?>">
        <?= icon('search'); ?>
        <span class="command-palette-trigger-label"><?= lang('Admin.search.trigger'); ?></span>
        <kbd class="command-palette-trigger-kbd" x-text="shortcut">Ctrl K</kbd>
    </a>
    <dialog class="command-palette-dialog" x-ref="dialog" aria-label="<?= esc(lang('Admin.search.dialog'), 'attr'); ?>"
            x-on:close="closed()" x-on:click="clickOutside($event)">
        <div class="command-palette-content">
            <div class="command-palette-search">
                <?= icon('search'); ?>
                <input type="text" name="q" x-ref="input" class="command-palette-input"
                       placeholder="<?= esc(lang('Admin.search.placeholder'), 'attr'); ?>"
                       aria-label="<?= esc(lang('Admin.search.placeholder'), 'attr'); ?>"
                       role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="command-palette-list"
                       x-bind:aria-activedescendant="activeId"
                       autocomplete="off" autocapitalize="off" spellcheck="false"
                       hx-get="<?= url_to('admin-search'); ?>" hx-trigger="input changed delay:200ms" hx-target="#command-palette-results" hx-sync="this:replace"
                       x-on:input="filter()" x-on:keydown="onKey($event)"
                       x-on:htmx:before-request="loadingStarted()" x-on:htmx:after-request="loadingFinished()">
                <kbd>Esc</kbd>
            </div>
            <div class="command-palette-list" id="command-palette-list" role="listbox" aria-label="<?= esc(lang('Admin.search.results'), 'attr'); ?>"
                 x-ref="list" x-on:mousemove="hover($event)">
                <div id="command-palette-results" x-on:htmx:after-swap="refresh()"></div>
                <?php if ($adminPalette !== []): ?>
                    <div role="group" aria-labelledby="command-palette-actions" data-palette-group>
                        <div class="command-palette-heading" id="command-palette-actions" role="presentation"><?= lang('Admin.search.actions'); ?></div>
                        <?php foreach ($adminPalette as $index => $action): ?>
                            <a href="<?= esc($action['url'], 'attr'); ?>" class="command-palette-item" role="option" aria-selected="false" tabindex="-1"
                               id="command-palette-action-<?= $index; ?>" data-palette-text="<?= esc($action['label'] . ' ' . $action['section'], 'attr'); ?>">
                                <span class="command-palette-icon"><?= icon($action['icon']); ?></span>
                                <span class="command-palette-text">
                                    <span class="command-palette-title"><?= esc($action['label']); ?></span>
                                    <span class="command-palette-subtitle"><?= esc($action['section']); ?></span>
                                </span>
                                <span class="command-palette-enter" aria-hidden="true"><?= icon('corner-down-left'); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="command-palette-empty" x-bind:hidden="hideEmpty" hidden><?= lang('Admin.search.nothing'); ?></div>
            </div>
            <div class="command-palette-footer" aria-hidden="true">
                <span><kbd>↑</kbd><kbd>↓</kbd> <?= lang('Admin.search.hintMove'); ?></span>
                <span><kbd>↵</kbd> <?= lang('Admin.search.hintOpen'); ?></span>
                <span><kbd>Esc</kbd> <?= lang('Admin.search.hintClose'); ?></span>
            </div>
        </div>
    </dialog>
</div>
