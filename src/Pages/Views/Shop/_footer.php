<?php
/**
 * The storefront footer on the dark band: the logo with the seller and
 * contacts, then columns with the top categories, the information pages
 * and the order forms; the copyright with the company ids at the bottom.
 *
 * @var string                                  $shopName
 * @var string|null                             $logoUrl
 * @var string                                  $companyName
 * @var list<string>                            $lines       address and company ids
 * @var string                                  $email
 * @var string                                  $phone
 * @var string                                  $phoneHref   digits and + only
 * @var list<array{label: string, url: string}> $categories  top categories of the shop
 * @var string|null                             $aboutUrl    the about page, when it has content
 * @var list<IgniterShop\Pages\ViewModels\PageLink> $links
 * @var list<array{label: string, url: string}> $formLinks   withdrawal and complaint forms, cookie settings
 */
$footerLink = 'text-on-band-muted underline-offset-4 transition-colors hover:text-on-band hover:underline';
$heading    = 'font-sans text-xs font-bold tracking-[0.14em] text-on-band uppercase';
?>
<footer class="band mt-20 border-t-2 border-line pb-24 text-sm lg:pb-0">
    <div class="container-shop grid grid-cols-2 gap-x-6 gap-y-10 py-12 lg:grid-cols-[1.4fr_1fr_1fr_1fr] lg:py-16">
        <section aria-labelledby="footer-seller" class="col-span-2 space-y-4 lg:col-span-1">
            <h2 id="footer-seller" class="sr-only"><?= esc(lang('Pages.footer.seller')); ?></h2>
            <?php if ($logoUrl !== null): ?>
                <img src="<?= esc($logoUrl, 'attr'); ?>" alt="<?= esc($shopName, 'attr'); ?>" class="h-12 w-auto brightness-0 invert" loading="lazy">
            <?php elseif ($shopName !== ''): ?>
                <p class="font-display text-3xl text-on-band"><?= esc($shopName); ?></p>
            <?php endif; ?>
            <address class="space-y-0.5 leading-relaxed text-on-band-muted not-italic">
                <?php if ($companyName !== ''): ?>
                    <span class="block font-bold text-on-band"><?= esc($companyName); ?></span>
                <?php endif; ?>
                <?php foreach ($lines as $line): ?>
                    <span class="block"><?= esc($line); ?></span>
                <?php endforeach; ?>
                <?php if ($email !== '' || $phone !== ''): ?>
                    <span class="block pt-2">
                        <?php if ($email !== ''): ?>
                            <a href="mailto:<?= esc($email); ?>" class="<?= $footerLink; ?>"><?= esc($email); ?></a>
                        <?php endif; ?>
                        <?php if ($email !== '' && $phone !== ''): ?><span aria-hidden="true"> · </span><?php endif; ?>
                        <?php if ($phone !== ''): ?>
                            <a href="tel:<?= esc($phoneHref); ?>" class="<?= $footerLink; ?>"><?= esc($phone); ?></a>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </address>
        </section>

        <?php if ($categories !== []): ?>
            <nav aria-labelledby="footer-shop">
                <h2 id="footer-shop" class="<?= $heading; ?>"><?= esc(lang('Pages.footer.shop')); ?></h2>
                <ul class="mt-4 space-y-2">
                    <?php foreach ($categories as $category): ?>
                        <li><a href="<?= esc($category['url']); ?>" class="<?= $footerLink; ?>"><?= esc($category['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

        <?php if ($links !== [] || $aboutUrl !== null): ?>
            <nav aria-labelledby="footer-pages">
                <h2 id="footer-pages" class="<?= $heading; ?>"><?= esc(lang('Pages.footer.pages')); ?></h2>
                <ul class="mt-4 space-y-2">
                    <?php if ($aboutUrl !== null): ?>
                        <li><a href="<?= esc($aboutUrl); ?>" class="<?= $footerLink; ?>" data-footer-about><?= esc(lang('Pages.footer.about')); ?></a></li>
                    <?php endif; ?>
                    <?php foreach ($links as $link): ?>
                        <li><a href="<?= esc($link->url()); ?>" class="<?= $footerLink; ?>"><?= esc($link->title); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

        <?php if ($formLinks !== []): ?>
            <nav aria-labelledby="footer-help">
                <h2 id="footer-help" class="<?= $heading; ?>"><?= esc(lang('Pages.footer.help')); ?></h2>
                <ul class="mt-4 space-y-2">
                    <?php foreach ($formLinks as $formLink): ?>
                        <li><a href="<?= esc($formLink['url'], 'attr'); ?>" class="<?= $footerLink; ?>" data-footer-form><?= esc($formLink['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
    <?php if ($companyName !== ''): ?>
        <div class="border-t border-band-line">
            <p class="container-shop flex flex-wrap justify-between gap-x-6 gap-y-1 py-5 text-xs text-on-band-muted">
                <span>&copy; <?= esc(date('Y')); ?> <?= esc($companyName); ?></span>
                <span><?= esc(lang('Pages.footer.rights')); ?></span>
            </p>
        </div>
    <?php endif; ?>
</footer>
