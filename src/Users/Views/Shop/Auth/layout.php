<?= $this->extend(config('Layouts')->shop); ?>

<?= $this->section('main'); ?>
<main class="flex flex-col items-center px-4 py-12 sm:px-6 sm:py-20">
    <div class="w-full max-w-sm rounded-card border border-line bg-surface p-6 shadow-raised sm:p-8">
        <?= $this->renderSection('content'); ?>
    </div>
</main>
<?= $this->endSection(); ?>
