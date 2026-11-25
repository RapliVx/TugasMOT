<?php
$url   = (string) ($url ?? '#');
$label = (string) ($label ?? 'Lihat lampiran');
$mime  = (string) ($mime ?? '');
$icon  = (string) ($icon ?? ($mime !== '' ? (str_starts_with($mime, 'image/') ? 'image' : 'picture_as_pdf') : 'attach_file'));
?>
<a
    class="attachment-link"
    href="<?= esc($url) ?>"
    target="_blank"
    rel="noopener"
>
    <span class="material-symbols-outlined" aria-hidden="true"><?= esc($icon) ?></span>
    <span><?= esc($label) ?></span>
</a>
