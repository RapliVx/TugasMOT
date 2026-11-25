<?php
$icon          = (string) ($icon ?? 'inbox');
$title         = (string) ($title ?? '');
$body          = (string) ($body ?? '');
$headingTag    = ($headingTag ?? 'h2') === 'h1' ? 'h1' : 'h2';
$roleAttr      = ! empty($role) ? 'role="' . esc((string) $role, 'attr') . '"' : '';
$actionHref    = (string) ($actionHref ?? '');
$actionLabel   = (string) ($actionLabel ?? '');
$actionVariant = (string) ($actionVariant ?? 'filled');
?>
<section class="empty-state" <?= $roleAttr ?>>
    <span class="material-symbols-outlined" aria-hidden="true"><?= esc($icon) ?></span>
    <<?= $headingTag ?> class="empty-state__title"><?= esc($title) ?></<?= $headingTag ?>>
    <p class="empty-state__body"><?= esc($body) ?></p>
    <?php if ($actionHref !== '' && $actionLabel !== ''): ?>
        <a class="btn-link btn-link--<?= esc($actionVariant, 'attr') ?>" href="<?= esc($actionHref) ?>"><?= esc($actionLabel) ?></a>
    <?php endif; ?>
</section>
