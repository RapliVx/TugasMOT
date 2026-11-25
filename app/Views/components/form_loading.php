<?php
$ariaLabel  = (string) ($ariaLabel ?? 'Sedang memproses');
$statusText = (string) ($statusText ?? 'Memproses...');
$wrapped    = $wrapped ?? true;
?>
<?php if ($wrapped): ?><div><?php endif; ?>
    <m-progress class="form-loading-bar" indeterminate hidden aria-label="<?= esc($ariaLabel, 'attr') ?>"></m-progress>
    <p class="form-loading-status" hidden><?= esc($statusText) ?></p>
<?php if ($wrapped): ?></div><?php endif; ?>
