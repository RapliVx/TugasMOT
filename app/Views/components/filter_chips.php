<?php
$activeValue = (string) ($activeValue ?? 'all');
$ariaLabel   = (string) ($ariaLabel ?? 'Filter status');
$chips       = is_array($chips ?? null) ? $chips : [];
?>
<div class="chips-scroll-wrap">
    <m-chips
        scrollable
        selection="single"
        selection-required
        value="<?= esc($activeValue, 'attr') ?>"
        data-filter-chips
        aria-label="<?= esc($ariaLabel, 'attr') ?>"
    >
        <?php foreach ($chips as $chip): ?>
            <m-chip variant="filter" value="<?= esc((string) ($chip['value'] ?? ''), 'attr') ?>" data-href="<?= esc((string) ($chip['href'] ?? ''), 'attr') ?>"><?= esc((string) ($chip['label'] ?? '')) ?></m-chip>
        <?php endforeach; ?>
    </m-chips>
</div>
