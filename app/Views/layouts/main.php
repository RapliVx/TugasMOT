<?php
$session    = session();
$isAuth     = $session->get('is_logged_in') === true;
$role       = (string) ($session->get('role') ?? '');
$homePath   = $isAuth ? ($role === 'admin' ? base_url('admin/monitor') : base_url('tasks')) : base_url('login');
$flashOk    = $session->getFlashdata('success');
$flashError = $session->getFlashdata('error');
$exportQs   = isset($exportQuery) && is_string($exportQuery) && $exportQuery !== '' ? '?' . $exportQuery : '';
$mainClass  = 'app-main ' . ($isAuth ? (! empty($hasFab) ? 'app-main--has-fab' : '') : 'app-main--guest');
?>
<!DOCTYPE html>
<html lang="id" data-theme="ocean" data-theme-mode="light">
<?= ui_component('layouts/partials/head', ['pageTitle' => $pageTitle ?? 'TugasMOT']) ?>
<body>
<div class="app-shell">
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

    <?= ui_component('layouts/partials/topbar', [
        'isAuth'    => $isAuth,
        'homePath'  => $homePath,
        'pageTitle' => $pageTitle ?? null,
    ]) ?>

    <main id="main-content" tabindex="-1" class="<?= esc(trim($mainClass), 'attr') ?>">
        <?= ui_component('layouts/partials/flash_messages', [
            'flashOk'    => $flashOk,
            'flashError' => $flashError,
        ]) ?>

        <?= $this->renderSection('content') ?>
    </main>

    <?= $this->renderSection('fab') ?>

    <?php if ($isAuth): ?>
        <?= ui_component('layouts/partials/bottom_nav', [
            'role'      => $role,
            'activeNav' => $activeNav ?? '',
            'exportQs'  => $exportQs,
        ]) ?>
    <?php endif; ?>
</div>
</body>
</html>
