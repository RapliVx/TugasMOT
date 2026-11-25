<?php
helper(['url', 'tugasmot']);

$session  = session();
$isAuth   = $session->get('is_logged_in') === true;
$role     = (string) ($session->get('role') ?? '');
$homePath = $isAuth ? ($role === 'admin' ? base_url('admin/monitor') : base_url('tasks')) : base_url('login');
$bodyText = ENVIRONMENT !== 'production' && isset($message) && is_string($message) && $message !== ''
    ? $message
    : 'Halaman atau data yang Anda cari tidak tersedia atau telah dipindahkan.';
?>
<!DOCTYPE html>
<html lang="id" data-theme="ocean" data-theme-mode="light">
<?= ui_component('layouts/partials/head', ['pageTitle' => 'Halaman Tidak Ditemukan']) ?>
<body>
<div class="app-shell">
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

    <?= ui_component('layouts/partials/topbar', [
        'isAuth'    => $isAuth,
        'homePath'  => $homePath,
        'pageTitle' => '404',
    ]) ?>

    <main id="main-content" tabindex="-1" class="app-main app-main--guest">
        <?= ui_component('components/empty_state', [
            'icon'          => 'search_off',
            'headingTag'    => 'h1',
            'role'          => 'alert',
            'title'         => 'Halaman Tidak Ditemukan (404)',
            'body'          => $bodyText,
            'actionHref'    => $homePath,
            'actionLabel'   => 'Kembali ke Halaman Utama',
            'actionVariant' => 'filled',
        ]) ?>
    </main>
</div>
</body>
</html>
