<?php
/**
 * The home page: the hero (stamp, big title, text, buttons and a short
 * fact beside a slideshow of the newest products), the running band, the newest
 * products in a sideways row, two promo tiles and the Instagram tiles.
 * The content comes from Settings › Home page (HomeController::content()).
 *
 * @var IgniterShop\Shop\ViewModels\PageMeta              $meta
 * @var list<IgniterShop\Shop\ViewModels\ProductCard>   $products
 * @var IgniterShop\Shop\ViewModels\HomeContent          $home
 */
$heading  = 'font-sans text-xs font-bold tracking-[0.14em] uppercase';
$igIcon   = '<svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8a4 4 0 0 1 4 -4h8a4 4 0 0 1 4 4v8a4 4 0 0 1 -4 4h-8a4 4 0 0 1 -4 -4z"/><path d="M9 12a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"/><path d="M16.5 7.5v.01"/></svg>';
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $meta->title; ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main>
    <?php if ($home->showHero): ?>
    <section class="container-shop grid gap-x-14 gap-y-5 pt-6 pb-10 sm:gap-y-6 sm:pt-10 lg:min-h-[calc(100svh-12.5rem)] lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:gap-x-12 xl:gap-x-16 lg:grid-rows-[auto_auto] lg:content-center lg:py-10" aria-labelledby="home-title" data-home-hero>
        <div class="hero-enter lg:col-start-1 lg:row-start-1 lg:self-end">
            <?php if ($home->eyebrow !== ''): ?>
                <p class="stamp mb-5"><span aria-hidden="true">★</span> <?= esc($home->eyebrow); ?></p>
            <?php endif; ?>
            <h1 id="home-title" class="text-[2.75rem] leading-[0.95] text-balance break-words sm:text-7xl lg:text-[4.25rem] xl:text-7xl">
                <?= esc($home->title); ?>
                <?php if ($home->accent !== ''): ?>
                    <span class="text-accent-ink"><?= esc($home->accent); ?></span>
                <?php endif; ?>
            </h1>
        </div>

        <?php if ($home->slides !== []): ?>
            <?php // Fades through the slides; only the first photo loads up front, heroSlides loads the next ones; swipe on touch screens; still for reduced motion (heroSlides, shop-ui.js) ?>
            <div class="hero-enter hero-enter-late relative order-3 mt-3 lg:order-none lg:mt-0 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-center" x-data="heroSlides" data-interval="<?= $home->slideInterval; ?>" x-bind:data-paused="pausedState"
                 x-on:mouseenter="pause()" x-on:mouseleave="resume()" x-on:focusin="pause()" x-on:focusout="resume()"
                 x-on:touchstart.passive="touchStart($event)" x-on:touchend.passive="touchEnd($event)"
                 role="region" aria-roledescription="<?= esc(lang('Shop.home.slideshow'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.home.slideshowLabel'), 'attr'); ?>" data-hero-slides>
                <div class="relative aspect-square overflow-hidden rounded-card border-2 border-line bg-canvas shadow-[6px_6px_0_var(--color-offset)] sm:aspect-[16/10] lg:aspect-square lg:max-h-[calc(100svh-20.5rem)] lg:min-h-[22rem] lg:w-full">
                    <?php foreach ($home->slides as $index => $slide): ?>
                        <?php $tag = $slide['href'] !== null ? 'a' : 'div'; ?>
                        <<?= $tag; ?> class="hero-slide group absolute inset-0 block"<?= $slide['href'] !== null ? ' href="' . esc($slide['href'], 'attr') . '"' : ''; ?>
                            data-slide="<?= $index; ?>" data-active="<?= $index === 0 ? 'true' : 'false'; ?>" x-bind:data-active="isActive(<?= $index; ?>)"
                            role="group" aria-roledescription="<?= esc(lang('Shop.home.slide'), 'attr'); ?>" aria-label="<?= esc(lang('Shop.home.slideOf', [$index + 1, count($home->slides)]), 'attr'); ?>"
                            <?= $index === 0 ? '' : 'aria-hidden="true" tabindex="-1"'; ?> x-bind:aria-hidden="hiddenState(<?= $index; ?>)" x-bind:tabindex="tabState(<?= $index; ?>)">
                            <?php if ($slide['image'] !== null): ?>
                                <?= $this->setVar('image', $slide['image'])
                                    ->setVar('sizes', '(min-width: 1024px) 52vw, 100vw')
                                    ->setVar('eager', $index === 0)
                                    ->setVar('deferred', $index !== 0)
                                    ->setVar('class', 'hero-slide-image size-full object-contain p-6 pb-24 sm:p-8 sm:pb-24 lg:p-10 lg:pb-28')
                                    ->include('IgniterShop\Shop\Views\Shop\_picture'); ?>
                            <?php elseif ($slide['src'] !== null): ?>
                                <img <?= $index === 0 ? '' : 'data-'; ?>src="<?= esc($slide['src'], 'attr'); ?>" alt="<?= esc($slide['alt'], 'attr'); ?>" class="hero-slide-image size-full object-contain p-6 pb-24 sm:p-8 sm:pb-24 lg:p-10 lg:pb-28" <?= $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?>>
                            <?php else: ?>
                                <span class="placeholder-image size-full" role="img" aria-label="<?= esc($slide['alt'] !== '' ? $slide['alt'] : lang('Shop.home.photo'), 'attr'); ?>"><span aria-hidden="true"><?= esc($slide['alt'] !== '' ? $slide['alt'] : lang('Shop.home.photo')); ?></span></span>
                            <?php endif; ?>
                            <?php if ($slide['title'] !== ''): ?>
                                <span class="hero-slide-caption absolute inset-x-3 bottom-3 flex items-center justify-between gap-3 rounded-control bg-surface/95 px-4 py-3 shadow-[3px_3px_0_var(--color-offset)] sm:inset-x-4 sm:bottom-4">
                                    <span class="min-w-0">
                                        <span class="block truncate font-bold group-hover:underline underline-offset-4"><?= esc($slide['title']); ?></span>
                                        <span class="block text-sm text-ink-muted"><?= esc($slide['price']); ?></span>
                                    </span>
                                    <span aria-hidden="true" class="shrink-0 text-xl">→</span>
                                </span>
                            <?php endif; ?>
                        </<?= $tag; ?>>
                    <?php endforeach; ?>
                </div>

                <?php if ($home->sticker !== ''): ?>
                    <p class="badge-round pointer-events-none absolute -top-5 right-3 z-10 scale-75 sm:scale-90 lg:-right-5 lg:scale-100"><?= esc($home->sticker); ?></p>
                <?php endif; ?>

                <?php if (count($home->slides) > 1): ?>
                    <div class="mt-4 flex items-center justify-between gap-4" hidden x-bind:hidden="!ready">
                        <div class="flex">
                            <?php foreach ($home->slides as $index => $slide): ?>
                                <button type="button" class="hero-dot" x-on:click="go(<?= $index; ?>)" x-bind:aria-current="currentState(<?= $index; ?>)"
                                        aria-label="<?= esc(lang('Shop.home.slideOf', [$index + 1, count($home->slides)]), 'attr'); ?>"><span class="hero-dot-bar"><span class="hero-dot-fill" x-on:animationend="next()"></span></span></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="rail-button" x-on:click="prev()" aria-label="<?= esc(lang('Shop.home.previousSlide'), 'attr'); ?>">←</button>
                            <button type="button" class="rail-button" x-on:click="next()" aria-label="<?= esc(lang('Shop.home.nextSlide'), 'attr'); ?>">→</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="hero-enter hero-enter-mid order-2 lg:order-none lg:col-start-1 lg:row-start-2 lg:self-start">
            <?php if ($home->text !== ''): ?>
                <p class="max-w-xl text-base leading-relaxed sm:text-xl"><?= esc($home->text); ?></p>
            <?php endif; ?>
            <div class="mt-5 grid grid-cols-2 gap-3 sm:mt-6 sm:flex sm:flex-wrap sm:gap-4 [&>.btn]:justify-center [&>.btn:only-child]:col-span-2">
                <?php if ($home->primary !== null): ?>
                    <a href="<?= esc($home->primary['url'], 'attr'); ?>" class="btn btn-primary"><?= esc($home->primary['label']); ?> →</a>
                <?php endif; ?>
                <?php if ($home->secondary !== null): ?>
                    <a href="<?= esc($home->secondary['url'], 'attr'); ?>" class="btn btn-secondary"><?= esc($home->secondary['label']); ?></a>
                <?php endif; ?>
            </div>
            <?php if ($home->statValue !== ''): ?>
                <p class="mt-8 flex max-w-md items-center gap-4 border-t-2 border-line pt-5" data-home-stat>
                    <span class="font-display text-5xl leading-none whitespace-nowrap text-accent-ink"><?= esc($home->statValue); ?></span>
                    <?php if ($home->statText !== ''): ?>
                        <span class="text-sm text-ink-muted"><?= esc($home->statText); ?></span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </section>
    <?php else: ?>
        <h1 class="sr-only"><?= esc($home->title); ?></h1>
    <?php endif; ?>

    <?php if ($home->band !== []): ?>
        <?php // Each track lists the items until it is wider than any screen; the repeats and the second track are hidden from screen readers and the tab order ?>
        <?php $bandRepeats = $home->bandRepeats(); ?>
        <nav class="marquee border-y-2 border-line py-3.5" aria-label="<?= esc(lang('Shop.home.categories'), 'attr'); ?>" data-home-band x-data="marquee">
            <?php foreach ([false, true] as $copy): ?>
                <ul class="marquee-track text-lg caps sm:text-2xl"<?= $copy ? ' aria-hidden="true"' : ' x-ref="track"'; ?>>
                    <?php for ($repeat = 0; $repeat < $bandRepeats; $repeat++): ?>
                        <?php $hidden = $copy || $repeat > 0; ?>
                        <?php foreach ($home->band as $item): ?>
                            <li class="whitespace-nowrap<?= $repeat > 0 ? ' marquee-repeat' : ''; ?>"<?= $repeat > 0 ? ' aria-hidden="true"' : ''; ?>>
                                <?php if ($item['url'] !== null): ?>
                                    <a href="<?= esc($item['url'], 'attr'); ?>" class="hover:text-accent-ink"<?= $hidden ? ' tabindex="-1"' : ''; ?>><?= esc($item['label']); ?></a>
                                <?php else: ?>
                                    <?= esc($item['label']); ?>
                                <?php endif; ?>
                            </li>
                            <li aria-hidden="true" class="text-accent-ink<?= $repeat > 0 ? ' marquee-repeat' : ''; ?>">✦</li>
                        <?php endforeach; ?>
                    <?php endfor; ?>
                </ul>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($home->showFeatured): ?>
    <section class="py-12 lg:py-16" aria-labelledby="home-newest" x-data="rail" data-home-featured>
        <div class="container-shop flex flex-wrap items-end justify-between gap-4">
            <h2 id="home-newest" class="max-w-xl text-5xl leading-none sm:text-6xl"><?= esc($home->featuredTitle); ?></h2>
            <div class="flex items-center gap-4">
                <a href="<?= esc(url_to('search'), 'attr'); ?>" class="link-caps"><?= esc(lang('Shop.home.allProducts')); ?> →</a>
                <?php if (count($products) > 1): ?>
                    <div class="hidden gap-2 sm:flex" hidden x-bind:hidden="!ready">
                        <button type="button" class="rail-button" x-on:click="prev()" x-bind:disabled="atStart" aria-label="<?= esc(lang('Shop.home.previous'), 'attr'); ?>" aria-controls="home-newest-rail">←</button>
                        <button type="button" class="rail-button" x-on:click="next()" x-bind:disabled="atEnd" aria-label="<?= esc(lang('Shop.home.next'), 'attr'); ?>" aria-controls="home-newest-rail">→</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($products === []): ?>
            <p class="container-shop mt-6 text-ink-muted"><?= esc(lang('Shop.home.empty')); ?></p>
        <?php else: ?>
            <?php // One row that scrolls sideways and runs past the right edge (.rail) ?>
            <ul id="home-newest-rail" class="rail mt-8" x-ref="track" x-on:scroll.debounce.100ms="update()" tabindex="0" aria-label="<?= esc($home->featuredTitle, 'attr'); ?>">
                <?php foreach ($products as $card): ?>
                    <?= $this->setVar('card', $card)->setVar('sizes', '(min-width: 2200px) 370px, (min-width: 1024px) 280px, (min-width: 640px) 44vw, 78vw')->include('IgniterShop\Shop\Views\Shop\_card'); ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($home->promos !== []): ?>
        <div class="container-shop grid gap-6 pb-12 lg:grid-cols-2 lg:pb-16" data-home-promos>
            <?php foreach ($home->promos as $index => $promo): ?>
                <section class="relative overflow-hidden rounded-card border-2 border-line p-8 sm:p-10 <?= $index === 0 ? 'bg-sticker' : 'bg-surface'; ?>" aria-labelledby="home-promo-<?= $index; ?>">
                    <?php if ($promo['eyebrow'] !== ''): ?>
                        <p class="<?= $heading; ?> <?= $index === 0 ? 'text-ink' : 'text-accent-ink'; ?>"><?= esc($promo['eyebrow']); ?></p>
                    <?php endif; ?>
                    <h2 id="home-promo-<?= $index; ?>" class="mt-3 max-w-md text-4xl leading-none text-balance sm:text-5xl"><?= esc($promo['title']); ?></h2>
                    <?php if ($promo['text'] !== ''): ?>
                        <p class="mt-5 max-w-md leading-relaxed <?= $index === 0 ? '' : 'text-ink-muted'; ?>"><?= esc($promo['text']); ?></p>
                    <?php endif; ?>
                    <?php if ($promo['url'] !== null && $promo['label'] !== ''): ?>
                        <a href="<?= esc($promo['url'], 'attr'); ?>" class="btn <?= $index === 0 ? 'btn-primary' : 'btn-secondary'; ?> mt-7"><?= esc($promo['label']); ?></a>
                    <?php endif; ?>
                    <?php if ($index === 0): ?>
                        <span aria-hidden="true" class="pointer-events-none absolute -right-10 -bottom-16 size-52 rounded-full border-2 border-dashed border-surface"></span>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($home->instagramUrl !== null && $home->instagramCount > 0): ?>
        <section class="container-shop pb-12 lg:pb-16" aria-labelledby="home-instagram" data-home-instagram>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="<?= $heading; ?> text-accent-ink"><?= esc(lang('Shop.home.instagram')); ?></p>
                    <h2 id="home-instagram" class="mt-2 text-4xl normal-case sm:text-5xl"><?= esc($home->instagramHandle); ?></h2>
                </div>
                <a href="<?= esc($home->instagramUrl, 'attr'); ?>" class="link-caps" target="_blank" rel="noopener"><?= esc(lang('Shop.home.instagramFollow')); ?> ↗</a>
            </div>
            <ul class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <?php for ($i = 0; $i < $home->instagramCount; $i++): ?>
                    <?php $post = $home->posts[$i] ?? null; ?>
                    <li>
                        <a href="<?= esc($post?->url ?? $home->instagramUrl, 'attr'); ?>" target="_blank" rel="noopener" class="group relative block aspect-square overflow-hidden rounded-card border-2 border-line"
                           aria-label="<?= esc($post !== null && $post->alt !== '' ? $post->alt : lang('Shop.home.instagramPost', [$i + 1]), 'attr'); ?>">
                            <?php if ($post !== null): ?>
                                <img src="<?= esc($post->imageUrl, 'attr'); ?>" alt="" class="size-full object-cover transition-transform duration-300 group-hover:scale-105" loading="lazy">
                            <?php else: ?>
                                <span class="placeholder-image size-full text-ink-muted"><?= $igIcon; ?></span>
                            <?php endif; ?>
                            <span aria-hidden="true" class="absolute inset-0 flex items-center justify-center bg-band/0 text-on-band opacity-0 transition group-hover:bg-band/40 group-hover:opacity-100"><?= $igIcon; ?></span>
                        </a>
                    </li>
                <?php endfor; ?>
            </ul>
        </section>
    <?php endif; ?>

</main>
<?= $this->endSection(); ?>
