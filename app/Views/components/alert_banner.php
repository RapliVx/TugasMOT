<?php
$variant  = (string) ($variant ?? 'info');
$icon     = (string) ($icon ?? 'info');
$role     = (string) ($role ?? ($variant === 'error' ? 'alert' : 'status'));
$idAttr   = ! empty($id) ? 'id="' . esc((string) $id, 'attr') . '"' : '';
$textId   = ! empty($textId) ? 'id="' . esc((string) $textId, 'attr') . '"' : '';
$hideAttr = ! empty($hidden) ? 'hidden' : '';
?>
<div <?= $idAttr ?> class="alert-banner alert-banner--<?= esc($variant, 'attr') ?>" role="<?= esc($role, 'attr') ?>" <?= $hideAttr ?>>
    <span class="material-symbols-outlined" aria-hidden="true"><?= esc($icon) ?></span>
    <?php if (isset($html)): ?>
        <div><?= $html ?></div>
    <?php else: ?>
        <span <?= $textId ?>><?= esc((string) ($message ?? '')) ?></span>
    <?php endif; ?>
</div>
