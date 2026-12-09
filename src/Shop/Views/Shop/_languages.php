<?php
/**
 * The language switcher: the current page in each language the shop runs
 * in (LanguageSwitcher). Not rendered for a shop in one language. Plain
 * links: a change of language is a full page in that language, boosted
 * like any other link.
 *
 * @var list<array{locale: string, code: string, name: string, url: string, current: bool}> $languages
 * @var string                                                                               $class extra classes of the list
 */
?>
<?php if (count($languages) > 1): ?>
    <ul class="flex items-center gap-1 text-sm font-bold tracking-[0.06em] <?= esc($class); ?>" aria-label="<?= esc(lang('Shop.nav.language'), 'attr'); ?>" data-language-switcher>
        <?php foreach ($languages as $language): ?>
            <li>
                <a href="<?= esc($language['url']); ?>" hreflang="<?= esc($language['locale'], 'attr'); ?>" lang="<?= esc($language['locale'], 'attr'); ?>"
                   title="<?= esc($language['name'], 'attr'); ?>"
                   <?= $language['current'] ? 'aria-current="true"' : ''; ?>
                   class="inline-flex h-9 min-w-9 items-center justify-center rounded-full px-2 transition-colors hover:bg-surface-muted aria-[current=true]:bg-ink aria-[current=true]:text-canvas">
                    <span aria-hidden="true"><?= esc($language['code']); ?></span><span class="sr-only"><?= esc($language['name']); ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
