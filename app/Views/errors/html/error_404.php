<?php
helper('url');
$bodyText = ENVIRONMENT !== 'production' && isset($message) && is_string($message) && $message !== ''
    ? $message
    : 'Halaman atau data yang Anda cari tidak tersedia atau telah dipindahkan.';
?>
<!DOCTYPE html>
<html lang="id" data-theme="ocean" data-theme-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 | TugasMOT</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0..1,0&display=swap">
    <script src="<?= base_url('assets/theme-init.js') ?>"></script>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body>
<div class="app-shell">
    <main id="main-content" tabindex="-1" class="app-main app-main--guest">
        <section class="empty-state" role="alert">
            <span class="material-symbols-outlined" aria-hidden="true">search_off</span>
            <h1 class="empty-state__title">Halaman Tidak Ditemukan (404)</h1>
            <p class="empty-state__body"><?= esc($bodyText) ?></p>
            <a class="btn-link btn-link--filled" href="<?= base_url('/') ?>">Kembali ke Halaman Utama</a>
        </section>
    </main>
</div>
</body>
</html>
