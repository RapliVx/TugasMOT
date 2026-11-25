<?php
$ariaLabel = (string) ($ariaLabel ?? 'Ringkasan monitoring');
$cards     = is_array($cards ?? null) ? $cards : [];
?>
<section class="kpi-grid" aria-label="<?= esc($ariaLabel, 'attr') ?>">
    <?php foreach ($cards as $card): ?>
        <?php
        $modifier = trim((string) ($card['modifier'] ?? ''));
        $cls      = 'kpi-card' . ($modifier !== '' ? ' kpi-card--' . $modifier : '');
        ?>
        <div class="<?= esc($cls, 'attr') ?>">
            <div class="kpi-card__top">
                <span class="kpi-card__label"><?= esc((string) ($card['label'] ?? '')) ?></span>
                <span class="material-symbols-outlined" aria-hidden="true"><?= esc((string) ($card['icon'] ?? 'analytics')) ?></span>
            </div>
            <span class="kpi-card__value"><?= esc((string) ($card['value'] ?? 0)) ?></span>
        </div>
    <?php endforeach; ?>
</section>
