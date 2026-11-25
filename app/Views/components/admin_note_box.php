<?php
$note         = (string) ($note ?? '');
$title        = (string) ($title ?? 'Catatan Verifikasi');
$verifierName = (string) ($verifierName ?? '');
$heading      = $verifierName !== '' ? "{$title} ({$verifierName})" : $title;
?>
<div class="admin-note-box">
    <span class="admin-note-box__title">
        <span class="material-symbols-outlined" aria-hidden="true">comment</span>
        <span><?= esc($heading) ?></span>
    </span>
    <span><?= nl2br(esc($note)) ?></span>
</div>
