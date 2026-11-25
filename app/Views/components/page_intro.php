<section class="page-intro">
    <h1 class="page-title"><?= esc($title ?? '') ?></h1>
    <?php if (! empty($subtitle)): ?>
        <p class="page-subtitle"><?= esc($subtitle) ?></p>
    <?php endif; ?>
</section>
