<?php
$cssVer = is_file(FCPATH . 'assets/app.css') ? (string) filemtime(FCPATH . 'assets/app.css') : '1';
$jsVer  = is_file(FCPATH . 'assets/app.js') ? (string) filemtime(FCPATH . 'assets/app.js') : '1';
?>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($pageTitle ?? 'TugasMOT') ?> | TugasMOT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0..1,0&display=swap">
    <script src="<?= base_url('assets/theme-init.js') ?>?v=<?= $jsVer ?>"></script>
    <link rel="stylesheet" href="<?= base_url('assets/app.css') ?>?v=<?= $cssVer ?>">
    <link rel="modulepreload" href="<?= base_url('assets/app.js') ?>?v=<?= $jsVer ?>">
    <script type="module" blocking="render" src="<?= base_url('assets/app.js') ?>?v=<?= $jsVer ?>"></script>
</head>
