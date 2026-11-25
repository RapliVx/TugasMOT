<?php
$session    = session();
$isAuth     = $session->get('is_logged_in') === true;
$role       = (string) ($session->get('role') ?? '');
$homePath   = $isAuth ? ($role === 'admin' ? base_url('admin/monitor') : base_url('tasks')) : base_url('login');
$flashOk    = $session->getFlashdata('success');
$flashError = $session->getFlashdata('error');
$exportQs   = isset($exportQuery) && is_string($exportQuery) && $exportQuery !== '' ? '?' . $exportQuery : '';
?>
<!DOCTYPE html>
<html lang="id" data-theme="ocean" data-theme-mode="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($pageTitle ?? 'TugasMOT') ?> | TugasMOT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0..1,0&display=swap">
<?php
$cssVer = is_file(FCPATH . 'assets/app.css') ? (string) filemtime(FCPATH . 'assets/app.css') : '1';
$jsVer  = is_file(FCPATH . 'assets/app.js') ? (string) filemtime(FCPATH . 'assets/app.js') : '1';
?>
    <script src="<?= base_url('assets/theme-init.js') ?>?v=<?= $jsVer ?>"></script>
    <link rel="stylesheet" href="<?= base_url('assets/app.css') ?>?v=<?= $cssVer ?>">
    <link rel="modulepreload" href="<?= base_url('assets/app.js') ?>?v=<?= $jsVer ?>">
    <script type="module" blocking="render" src="<?= base_url('assets/app.js') ?>?v=<?= $jsVer ?>"></script>
</head>
<body>
<div class="app-shell">
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

    <header class="app-topbar">
        <m-top-app-bar type="small" no-scroll aria-label="Bilah aplikasi">
            <a class="app-topbar__wordmark" href="<?= esc($homePath) ?>">
                <span>TugasMOT</span>
                <?php if ($isAuth && isset($pageTitle)): ?>
                    <span class="app-topbar__page"><?= esc($pageTitle) ?></span>
                <?php endif; ?>
            </a>

            <div slot="trailing" class="topbar-actions">
                <m-icon-button
                    id="theme-toggle"
                    data-theme-toggle
                    aria-label="Beralih ke mode gelap"
                    aria-pressed="false"
                    icon='<span class="material-symbols-outlined" aria-hidden="true">dark_mode</span>'
                ></m-icon-button>

                <?php if ($isAuth): ?>
                    <form method="post" action="<?= base_url('logout') ?>" class="inline-post-form">
                        <?= csrf_field() ?>
                        <m-icon-button
                            type="submit"
                            aria-label="Keluar dari akun"
                            icon='<span class="material-symbols-outlined" aria-hidden="true">logout</span>'
                        ></m-icon-button>
                    </form>
                <?php endif; ?>
            </div>
        </m-top-app-bar>
    </header>

    <main id="main-content" tabindex="-1" class="app-main <?= $isAuth ? (! empty($hasFab) ? 'app-main--has-fab' : '') : 'app-main--guest' ?>">
        <?php if (is_string($flashOk) && $flashOk !== ''): ?>
            <div class="alert-banner alert-banner--success" role="status">
                <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                <span><?= esc($flashOk) ?></span>
            </div>
            <m-snackbar data-flash-snackbar message="<?= esc($flashOk) ?>" duration="short" dismissible close-label="Tutup notifikasi"></m-snackbar>
        <?php endif; ?>

        <?php if (is_string($flashError) && $flashError !== ''): ?>
            <div class="alert-banner alert-banner--error" role="alert">
                <span class="material-symbols-outlined" aria-hidden="true">error</span>
                <span><?= esc($flashError) ?></span>
            </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>
    </main>

    <?= $this->renderSection('fab') ?>

    <?php if ($isAuth): ?>
        <nav class="app-bottom-nav" aria-label="Navigasi utama">
            <m-navigation-bar value="<?= esc($activeNav ?? '') ?>" item-layout="vertical" aria-label="Navigasi utama">
                <?php if ($role === 'admin'): ?>
                    <m-navigation-bar-item
                        value="monitor"
                        href="<?= base_url('admin/monitor') ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">fact_check</span>'
                        selected-icon='<span class="material-symbols-outlined" aria-hidden="true">fact_check</span>'
                    >Monitoring</m-navigation-bar-item>
                    <m-navigation-bar-item
                        value="export"
                        href="<?= esc(base_url('admin/monitor/export') . $exportQs) ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">download</span>'
                    >Export</m-navigation-bar-item>
                    <m-navigation-bar-item
                        value="profile"
                        href="<?= base_url('profile') ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">person</span>'
                        selected-icon='<span class="material-symbols-outlined" aria-hidden="true">person</span>'
                    >Profil</m-navigation-bar-item>
                <?php else: ?>
                    <m-navigation-bar-item
                        value="tasks"
                        href="<?= base_url('tasks') ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">task_alt</span>'
                        selected-icon='<span class="material-symbols-outlined" aria-hidden="true">task_alt</span>'
                    >Tugas Saya</m-navigation-bar-item>
                    <m-navigation-bar-item
                        value="create"
                        href="<?= base_url('tasks/create') ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">add_circle</span>'
                        selected-icon='<span class="material-symbols-outlined" aria-hidden="true">add_circle</span>'
                    >Setor Tugas</m-navigation-bar-item>
                    <m-navigation-bar-item
                        value="profile"
                        href="<?= base_url('profile') ?>"
                        icon='<span class="material-symbols-outlined" aria-hidden="true">person</span>'
                        selected-icon='<span class="material-symbols-outlined" aria-hidden="true">person</span>'
                    >Profil</m-navigation-bar-item>
                <?php endif; ?>
            </m-navigation-bar>
        </nav>
    <?php endif; ?>
</div>
</body>
</html>
