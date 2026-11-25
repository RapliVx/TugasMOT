<?php
$ariaLabel = (string) ($ariaLabel ?? 'Ringkasan status');
$tiles     = is_array($tiles ?? null) ? $tiles : [];
?>
<section class="status-strip" aria-label="<?= esc($ariaLabel, 'attr') ?>">
    <?php foreach ($tiles as $tile): ?>
        <?php
        $modifier = trim((string) ($tile['modifier'] ?? ''));
        $cls      = 'status-tile' . ($modifier !== '' ? ' status-tile--' . $modifier : '');
        ?>
        <a class="<?= esc($cls, 'attr') ?>" href="<?= esc((string) ($tile['href'] ?? '#')) ?>">
            <?php if (! empty($tile['icon'])): ?>
                <span class="material-symbols-outlined status-tile__icon" aria-hidden="true"><?= esc((string) $tile['icon']) ?></span>
            <?php endif; ?>
            <span class="status-tile__value"><?= esc((string) ($tile['value'] ?? 0)) ?></span>
            <span class="status-tile__label"><?= esc((string) ($tile['label'] ?? '')) ?></span>
        </a>
    <?php endforeach; ?>
</section>
