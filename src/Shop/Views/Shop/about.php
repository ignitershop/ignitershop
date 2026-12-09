<?php
/**
 * The about page: the headline, the first paragraph and the photo on the
 * first screen (the photo whole, sized to the screen), the rest of the
 * text as a signed letter, the steps of the making on a line that draws
 * itself while scrolling (CSS scroll-driven, static without support or
 * with reduced motion), the latest Instagram posts, a row of figures, the people with their phone numbers and a dark band
 * with a button. Content from Settings › About us (AboutController).
 *
 * @var IgniterShop\Shop\ViewModels\PageMeta                                                   $meta
 * @var string                                                                             $eyebrow
 * @var string                                                                             $title
 * @var string                                                                             $accent
 * @var list<string>                                                                       $paragraphs
 * @var string|null                                                                        $photo
 * @var string                                                                             $photoAlt
 * @var string                                                                             $stepsTitle
 * @var list<list<string>>                                                                 $steps      [title, text]
 * @var string                                                                             $signature
 * @var array{url: string, handle: string, posts: list<IgniterShop\Shop\ViewModels\InstagramPost>}|null $instagram
 * @var list<list<string>>                                                                 $stats      [value, label]
 * @var list<array{name: string, role: string, phone: string, phoneHref: string, photo: string|null}> $people
 * @var array{title: string, text: string, label: string, url: string|null}|null          $cta
 */
$heading = 'font-sans text-xs font-bold tracking-[0.14em] uppercase';
$lead    = $paragraphs[0] ?? '';
$letter  = array_slice($paragraphs, 1);
?>
<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('title'); ?><?= $meta->title; ?><?= $this->endSection(); ?>

<?= $this->section('head'); ?>
<?= $this->setVar('meta', $meta)->include('IgniterShop\Shop\Views\Shop\_meta'); ?>
<?= $this->endSection(); ?>

<?= $this->section('main'); ?>
<main>
    <section class="container-shop grid items-center gap-x-14 gap-y-8 py-8 sm:py-12 lg:min-h-[calc(100svh-8.5rem)] lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)] lg:py-10" aria-labelledby="about-title">
        <div class="hero-enter">
            <?php if ($eyebrow !== ''): ?>
                <p class="stamp mb-6"><?= esc($eyebrow); ?></p>
            <?php endif; ?>
            <h1 id="about-title" class="text-[2.6rem] leading-[0.95] text-balance break-words sm:text-6xl xl:text-7xl">
                <?= esc($title); ?>
                <?php if ($accent !== ''): ?>
                    <span class="text-accent-ink"><?= esc($accent); ?></span>
                <?php endif; ?>
            </h1>
            <?php if ($lead !== ''): ?>
                <p class="mt-6 max-w-xl text-lg leading-relaxed sm:text-xl"><?= nl2br(esc($lead)); ?></p>
            <?php endif; ?>
        </div>

        <?php // Whole on large screens: as high as the screen allows, never cropped ?>
        <div class="hero-enter hero-enter-late">
            <figure class="about-photo mx-auto w-full max-w-sm rounded-card border-2 border-line bg-surface p-3 pb-4 shadow-[6px_6px_0_var(--color-offset)] sm:max-w-md lg:w-fit lg:max-w-none">
                <?php if ($photo !== null): ?>
                    <img src="<?= esc($photo, 'attr'); ?>" alt="<?= esc($photoAlt, 'attr'); ?>" class="aspect-[4/5] w-full rounded-[4px] object-cover object-top lg:aspect-auto lg:h-auto lg:max-h-[min(44rem,calc(100svh-17rem))] lg:w-auto lg:max-w-full" fetchpriority="high">
                <?php else: ?>
                    <div class="placeholder-image aspect-[4/5] w-full rounded-[4px] lg:h-[calc(100svh-17rem)] lg:max-h-[44rem] lg:min-h-[26rem] lg:w-auto" role="img" aria-label="<?= esc($photoAlt !== '' ? $photoAlt : lang('Shop.home.photo'), 'attr'); ?>">
                        <span aria-hidden="true"><?= esc($photoAlt !== '' ? $photoAlt : lang('Shop.home.photo')); ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($signature !== ''): ?>
                    <figcaption class="mt-3 text-center font-display text-2xl"><?= esc($signature); ?></figcaption>
                <?php endif; ?>
            </figure>
        </div>
    </section>

    <?php if ($letter !== [] || $signature !== ''): ?>
        <section class="border-y-2 border-line bg-surface/70" aria-label="<?= esc($signature !== '' ? lang('Shop.about.withLove') . ', ' . $signature : $title, 'attr'); ?>" data-about-letter>
            <div class="container-shop py-14 lg:py-20">
                <article class="about-letter mx-auto max-w-2xl space-y-6 text-lg leading-relaxed sm:text-xl">
                    <?php foreach ($letter as $paragraph): ?>
                        <p><?= nl2br(esc($paragraph)); ?></p>
                    <?php endforeach; ?>
                    <?php if ($signature !== ''): ?>
                        <p class="pt-4 text-right">
                            <span class="block text-sm caps text-ink-muted"><?= esc(lang('Shop.about.withLove')); ?></span>
                            <span class="mt-1 block font-display text-4xl sm:text-5xl"><?= esc($signature); ?></span>
                        </p>
                    <?php endif; ?>
                </article>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($steps !== []): ?>
        <section class="container-shop py-14 lg:py-20" aria-labelledby="about-steps" data-about-steps>
            <h2 id="about-steps" class="text-center text-4xl sm:text-5xl"><?= esc($stepsTitle !== '' ? $stepsTitle : lang('Shop.about.steps')); ?></h2>
            <ol class="timeline relative mx-auto mt-12 max-w-4xl">
                <span aria-hidden="true" class="absolute top-6 bottom-6 left-6 w-0.5 -translate-x-1/2 bg-line lg:left-1/2">
                    <span class="timeline-progress absolute inset-0 bg-accent"></span>
                </span>
                <?php foreach ($steps as $index => [$stepTitle, $stepText]): ?>
                    <li class="timeline-step relative pb-12 pl-20 last:pb-0 lg:grid lg:grid-cols-2 lg:gap-24 lg:pl-0">
                        <span aria-hidden="true" class="absolute top-0 left-6 flex size-12 -translate-x-1/2 items-center justify-center rounded-full border-2 border-canvas bg-ink font-display text-xl text-canvas lg:left-1/2"><?= $index + 1; ?></span>
                        <div class="<?= $index % 2 === 0 ? 'lg:col-start-1 lg:text-right' : 'lg:col-start-2'; ?> pt-1.5">
                            <p class="font-display text-3xl leading-tight"><?= esc($stepTitle); ?></p>
                            <p class="mt-2 leading-relaxed text-ink-muted"><?= esc($stepText); ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>

    <?php if ($instagram !== null && $instagram['posts'] !== []): ?>
        <section class="border-t-2 border-line" aria-labelledby="about-instagram" data-about-instagram>
            <div class="container-shop py-12 lg:py-16">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="<?= $heading; ?> text-accent-ink"><?= esc(lang('Shop.home.instagram')); ?></p>
                        <h2 id="about-instagram" class="mt-2 text-4xl normal-case sm:text-5xl"><?= esc($instagram['handle']); ?></h2>
                    </div>
                    <a href="<?= esc($instagram['url'], 'attr'); ?>" class="link-caps" target="_blank" rel="noopener"><?= esc(lang('Shop.home.instagramFollow')); ?> ↗</a>
                </div>
                <ul class="mt-8 grid grid-cols-3 gap-2 sm:gap-3 lg:grid-cols-6">
                    <?php foreach ($instagram['posts'] as $index => $post): ?>
                        <li>
                            <a href="<?= esc($post->url, 'attr'); ?>" target="_blank" rel="noopener" class="group block aspect-square overflow-hidden rounded-card border-2 border-line"
                               aria-label="<?= esc($post->alt !== '' ? $post->alt : lang('Shop.home.instagramPost', [$index + 1]), 'attr'); ?>">
                                <img src="<?= esc($post->imageUrl, 'attr'); ?>" alt="" class="size-full object-cover transition-transform duration-300 group-hover:scale-105" loading="lazy">
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($stats !== []): ?>
        <div class="border-y-2 border-line">
            <dl class="container-shop grid grid-cols-2 lg:grid-cols-4" data-about-stats>
                <?php foreach ($stats as $index => [$value, $label]): ?>
                    <div class="flex flex-col-reverse gap-2 border-line py-8 <?= $index % 2 === 1 ? 'border-l-2 pl-6' : ($index > 0 ? 'lg:border-l-2 lg:pl-6' : ''); ?> <?= $index >= 2 ? 'border-t-2 lg:border-t-0' : ''; ?>">
                        <dt class="<?= $heading; ?>"><?= esc($label); ?></dt>
                        <dd class="font-display text-5xl leading-none sm:text-6xl <?= $index === 2 ? 'text-accent-ink' : ''; ?>"><?= esc($value); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endif; ?>

    <?php if ($people !== []): ?>
        <section class="border-b-2 border-line" aria-label="<?= esc(lang('Shop.about.people'), 'attr'); ?>">
            <ul class="container-shop grid lg:grid-cols-2" data-about-people>
                <?php foreach ($people as $index => $person): ?>
                    <li class="flex items-center gap-6 py-8 <?= $index % 2 === 1 ? 'border-t-2 border-line lg:border-t-0 lg:border-l-2 lg:pl-10' : ''; ?> <?= $index >= 2 ? 'border-t-2 border-line' : ''; ?>">
                        <?php if ($person['photo'] !== null): ?>
                            <img src="<?= esc($person['photo'], 'attr'); ?>" alt="" class="size-24 shrink-0 rounded-full border-2 border-line object-cover sm:size-28" loading="lazy">
                        <?php else: ?>
                            <span aria-hidden="true" class="placeholder-image size-24 shrink-0 rounded-full border-2 border-line sm:size-28"></span>
                        <?php endif; ?>
                        <div>
                            <p class="font-display text-3xl leading-tight"><?= esc($person['name']); ?></p>
                            <?php if ($person['role'] !== ''): ?>
                                <p class="mt-1 <?= $heading; ?> text-accent-ink"><?= esc($person['role']); ?></p>
                            <?php endif; ?>
                            <?php if ($person['phone'] !== ''): ?>
                                <p class="mt-2 font-bold"><a href="tel:<?= esc($person['phoneHref'], 'attr'); ?>" class="hover:underline underline-offset-4"><?= esc($person['phone']); ?></a></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($cta !== null): ?>
        <?php $external = $cta['url'] !== null && ! str_starts_with($cta['url'], site_url()); ?>
        <section class="container-shop py-14 lg:py-20" aria-labelledby="about-cta" data-about-cta>
            <div class="grid items-center gap-8 rounded-card border-2 border-line bg-surface p-6 shadow-[6px_6px_0_var(--color-offset)] sm:p-10 lg:grid-cols-[minmax(0,1fr)_auto] lg:gap-14 lg:p-14">
                <div>
                    <h2 id="about-cta" class="text-4xl leading-[0.95] text-balance sm:text-5xl lg:text-6xl"><?= esc($cta['title']); ?></h2>
                    <?php if ($cta['text'] !== ''): ?>
                        <p class="mt-5 max-w-2xl text-lg leading-relaxed text-ink-muted"><?= esc($cta['text']); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($cta['url'] !== null && $cta['label'] !== ''): ?>
                    <a href="<?= esc($cta['url'], 'attr'); ?>" class="group btn btn-primary justify-between gap-6 px-6 py-4 text-lg sm:justify-center"<?= $external ? ' target="_blank" rel="noopener"' : ''; ?>>
                        <span><?= esc($cta['label']); ?></span>
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 group-hover:-translate-y-0.5"><?= $external ? '↗' : '→'; ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</main>
<?= $this->endSection(); ?>
